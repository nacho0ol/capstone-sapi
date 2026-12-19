<?php

namespace App\Services;

use App\Models\PengaturanSistem;
use App\Models\Piutang;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    /**
     * Kirim pesan teks ke Telegram melalui Bot API.
     */
    public static function sendMessage($chatId, $text, $botToken = null): array
    {
        if (!$botToken) {
            $pengaturan = PengaturanSistem::first();
            $botToken = $pengaturan->telegram_bot_token ?? null;
        }

        $chatId = trim((string) $chatId);
        $botToken = trim((string) $botToken);

        if ($botToken === '' || $chatId === '') {
            return [
                'success' => false,
                'message' => 'Telegram Bot Token atau Chat ID belum dikonfigurasi.',
            ];
        }

        $res = self::sendMessageInternal($chatId, (string) $text, $botToken);

        return [
            'success' => $res['success'],
            'message' => $res['message'],
        ];
    }

    /**
     * Alias untuk konsistensi penamaan.
     */
    public static function kirimPengingatJatuhTempo(): array
    {
        return (new self())->kirimPengingatPiutang();
    }

    /**
     * Kueri piutang belum lunas yang mendekati / melewati jatuh tempo
     * dan kirimkan notifikasi ke Telegram pemilik.
     */
    public function kirimPengingatPiutang(): array
    {
        $pengaturan = PengaturanSistem::first();

        if (!$pengaturan || !$pengaturan->is_notif_aktif) {
            return [
                'success'  => false,
                'terkirim' => 0,
                'detail'   => [],
                'message'  => 'Notifikasi Telegram dinonaktifkan di sistem.',
            ];
        }

        $botToken = trim((string) ($pengaturan->telegram_bot_token ?? ''));
        $chatId = trim((string) ($pengaturan->telegram_chat_id ?? ''));

        if ($botToken === '' || $chatId === '') {
            return [
                'success'  => false,
                'terkirim' => 0,
                'detail'   => [],
                'message'  => 'Bot Token atau Chat ID belum diatur di menu Keuangan.',
            ];
        }

        $hMinusConfig = $pengaturan->h_minus_notifikasi ?? [];
        if (is_string($hMinusConfig)) {
            $hMinusConfig = json_decode($hMinusConfig, true) ?? [];
        }
        $hMinusConfig = is_array($hMinusConfig) ? array_map('strval', $hMinusConfig) : [];

        // Ambil semua piutang yang belum lunas
        $daftarPiutang = Piutang::with('pesanan.pelanggan')
            ->where('is_deleted', 0)
            ->whereIn('status_piutang', ['Belum Lunas', 'Sebagian'])
            ->whereHas('pesanan', function ($q) {
                $q->where('is_deleted', 0)
                    ->whereNotIn('status_pemesanan', ['Ditolak', 'Dibatalkan', 'ditolak', 'dibatalkan']);
            })
            ->get();

        $today = Carbon::today();
        $jumlahTerkirim = 0;
        $jumlahGagal = 0;
        $stoppedEarly = false;
        $detailTerkirim = [];
        $lastError = null;

        $templateDefault = "Halo {nama},\nTagihan piutang Anda sebesar Rp {tagihan} akan jatuh tempo pada {jatuh_tempo}.";
        $templateRaw = trim((string) ($pengaturan->template_tagihan ?? ''));
        $templateDasar = $templateRaw !== '' ? $templateRaw : $templateDefault;

        foreach ($daftarPiutang as $piutang) {
            $jatuhTempo = Carbon::parse($piutang->tgl_jatuh_tempo)->startOfDay();
            $selisihHari = (int) $today->diffInDays($jatuhTempo, false); // negatif jika sudah lewat

            $harusKirim = false;
            $keteranganWaktu = '';

            if ($selisihHari === 0 && in_array('0', $hMinusConfig, true)) {
                $harusKirim = true;
                $keteranganWaktu = '🚨 <b>[HARI INI JATUH TEMPO]</b>';
            } elseif ($selisihHari > 0 && in_array((string) $selisihHari, $hMinusConfig, true)) {
                $harusKirim = true;
                $keteranganWaktu = "⏳ <b>[H-{$selisihHari} JATUH TEMPO]</b>";
            } elseif ($selisihHari < 0) {
                $harusKirim = true;
                $hariLewat = abs($selisihHari);
                $keteranganWaktu = "⚠️ <b>[LEWAT JATUH TEMPO ({$hariLewat} hari)]</b>";
            }

            if (!$harusKirim) {
                continue;
            }

            $namaPelanggan = (string) ($piutang->pesanan?->pelanggan?->nama_pelanggan ?? 'Pelanggan');
            $sisaTagihan = max(0, (int) $piutang->total_tagihan - (int) $piutang->jumlah_terbayar);
            $tglJatuhTempoFormat = Carbon::parse($piutang->tgl_jatuh_tempo)->locale('id')->translatedFormat('d F Y');

            $pesan = str_replace(
                ['{nama}', '{tagihan}', '{jatuh_tempo}', '{id_pesanan}'],
                [
                    e($namaPelanggan),
                    number_format($sisaTagihan, 0, ',', '.'),
                    e($tglJatuhTempoFormat),
                    e((string) $piutang->id_pesanan),
                ],
                $templateDasar
            );

            $pesanFinal = "📢 <b>PENGINGAT PIUTANG OLIVIA MEAT</b>\n"
                . "{$keteranganWaktu}\n"
                . 'No. Order: <b>' . e((string) $piutang->id_pesanan) . "</b>\n\n"
                . $pesan . "\n\n"
                . '<i>Status: ' . e((string) $piutang->status_piutang)
                . ' | Terbayar: Rp ' . number_format((int) $piutang->jumlah_terbayar, 0, ',', '.') . '</i>';

            $res = self::sendMessageInternal($chatId, $pesanFinal, $botToken);
            if ($res['success']) {
                $jumlahTerkirim++;
                $detailTerkirim[] = "{$piutang->id_pesanan} ({$namaPelanggan})";
            } else {
                $jumlahGagal++;
                $lastError = $res['message'];

                // Hentikan batch jika token/Chat ID bermasalah atau koneksi timeout agar tidak memicu 504
                if ($res['stop_batch']) {
                    $stoppedEarly = true;
                    break;
                }
            }
        }

        if ($jumlahTerkirim === 0 && $jumlahGagal > 0) {
            return [
                'success'  => false,
                'terkirim' => 0,
                'detail'   => [],
                'message'  => "Gagal mengirim pengingat piutang. {$lastError}",
            ];
        }

        if ($jumlahTerkirim === 0) {
            return [
                'success'  => true,
                'terkirim' => 0,
                'detail'   => [],
                'message'  => 'Tidak ada tagihan piutang yang memenuhi jadwal pengingat hari ini.',
            ];
        }

        $msg = "Berhasil mengirim {$jumlahTerkirim} notifikasi pengingat piutang.";
        if ($jumlahGagal > 0) {
            $msg = $stoppedEarly
                ? "Terkirim {$jumlahTerkirim} notifikasi, pengiriman sisanya dihentikan karena kendala: {$lastError}"
                : "Terkirim {$jumlahTerkirim} notifikasi ({$jumlahGagal} gagal). Kendala terakhir: {$lastError}";
        }

        return [
            'success'  => true,
            'terkirim' => $jumlahTerkirim,
            'detail'   => $detailTerkirim,
            'message'  => $msg,
        ];
    }

    /**
     * Eksekusi HTTP POST ke Telegram Bot API dengan paksa IPv4 dan sensor token.
     */
    private static function sendMessageInternal(string $chatId, string $text, string $botToken): array
    {
        $url = "https://api.telegram.org/bot{$botToken}/sendMessage";

        try {
            $response = Http::timeout(15)
                ->withOptions([
                    'connect_timeout'  => 10,
                    'force_ip_resolve' => 'v4',
                ])
                ->post($url, [
                    'chat_id'    => $chatId,
                    'text'       => $text,
                    'parse_mode' => 'HTML',
                ]);

            if ($response->successful()) {
                return [
                    'success'    => true,
                    'message'    => 'Pesan berhasil terkirim ke Telegram!',
                    'stop_batch' => false,
                ];
            }

            $status = $response->status();
            $errorMsg = self::maskToken((string) ($response->json('description') ?? 'Gagal menghubungi Telegram API.'));
            Log::error("Telegram API Error ({$status}): {$errorMsg}");

            if ($status === 401 || $status === 404) {
                return [
                    'success'    => false,
                    'message'    => 'Token Bot Telegram tidak valid atau salah format. Pastikan token dari @BotFather benar (tanpa spasi dan tanpa awalan "bot").',
                    'stop_batch' => true,
                ];
            }

            if ($status === 400 && stripos($errorMsg, 'chat not found') !== false) {
                return [
                    'success'    => false,
                    'message'    => 'Chat ID tidak ditemukan. Pastikan Chat ID benar dan Anda sudah membuka bot lalu menekan tombol START.',
                    'stop_batch' => true,
                ];
            }

            if ($status === 400 && stripos($errorMsg, "can't parse entities") !== false) {
                return [
                    'success'    => false,
                    'message'    => 'Format HTML pada pesan Telegram tidak valid. Periksa karakter "<" atau ">" pada template tagihan.',
                    'stop_batch' => false,
                ];
            }

            if ($status === 403) {
                return [
                    'success'    => false,
                    'message'    => 'Bot diblokir atau belum pernah di-START oleh akun Telegram tujuan.',
                    'stop_batch' => true,
                ];
            }

            if ($status === 429) {
                return [
                    'success'    => false,
                    'message'    => 'Terlalu banyak permintaan ke Telegram. Silakan coba beberapa saat lagi.',
                    'stop_batch' => true,
                ];
            }

            return [
                'success'    => false,
                'message'    => "Telegram Error ({$status}): {$errorMsg}",
                'stop_batch' => false,
            ];
        } catch (ConnectionException $e) {
            Log::warning('Telegram ConnectionException: ' . self::maskToken($e->getMessage()));

            return [
                'success'    => false,
                'message'    => 'Koneksi ke server Telegram timeout atau terputus. Silakan coba kirim ulang beberapa saat lagi.',
                'stop_batch' => true,
            ];
        } catch (\Throwable $e) {
            Log::error('Telegram Service Exception: ' . self::maskToken($e->getMessage()));

            return [
                'success'    => false,
                'message'    => 'Terjadi kesalahan saat mengirim pesan ke Telegram.',
                'stop_batch' => true,
            ];
        }
    }

    /**
     * Sensor token bot dari URL maupun pesan error sebelum dicatat ke log.
     */
    private static function maskToken(string $message): string
    {
        $masked = (string) preg_replace('/(\/bot)[^\/\s?#]+/i', '$1***', $message);

        return (string) preg_replace('/\bbot\d+:[A-Za-z0-9_-]+/i', 'bot***', $masked);
    }
}