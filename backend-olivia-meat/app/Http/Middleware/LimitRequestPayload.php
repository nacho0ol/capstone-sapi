<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitRequestPayload
{
    private const MAX_DEFAULT_BYTES = 10240; // 10 KB
    private const MAX_UPLOAD_BYTES = 15728640; // 15 MB (batas foto 2 MB divalidasi di controller)
    private const MAX_FILE_COUNT = 1;

    public function handle(Request $request, Closure $next): Response
    {
        if (strlen((string) $request->getQueryString()) > self::MAX_DEFAULT_BYTES) {
            return $this->reject($request, 'Parameter query melebihi batas maksimal.');
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $isUploadRoute = $request->is('produk', 'produk/*')
            && in_array($request->method(), ['POST', 'PUT', 'PATCH'], true);

        $fileCount = $this->countUploadedFiles($request->allFiles());

        if (!$isUploadRoute && $fileCount > 0) {
            return $this->reject($request, 'Endpoint ini tidak menerima unggahan file.');
        }

        if ($fileCount > self::MAX_FILE_COUNT) {
            return $this->reject($request, 'Maksimal 1 file yang dapat diunggah per permintaan.');
        }

        $maxBytes = $isUploadRoute ? self::MAX_UPLOAD_BYTES : self::MAX_DEFAULT_BYTES;
        $contentLength = (int) $request->header('Content-Length', 0);

        if ($contentLength > $maxBytes) {
            return $this->reject($request, 'Ukuran data yang dikirim melebihi batas maksimal.');
        }

        if (!$isUploadRoute) {
            $rawSize = strlen((string) $request->getContent());
            $postSize = strlen((string) json_encode($request->post()));
            if ($rawSize > self::MAX_DEFAULT_BYTES || $postSize > self::MAX_DEFAULT_BYTES) {
                return $this->reject($request, 'Ukuran payload melebihi batas maksimal 10 KB.');
            }
        } else {
            $nonFilePayload = (string) json_encode($request->except(array_keys($request->allFiles())));
            if (strlen($nonFilePayload) > self::MAX_DEFAULT_BYTES) {
                return $this->reject($request, 'Ukuran input teks melebihi batas maksimal 10 KB.');
            }
        }

        return $next($request);
    }

    private function countUploadedFiles(array $files): int
    {
        $count = 0;
        foreach ($files as $file) {
            $count += is_array($file) ? $this->countUploadedFiles($file) : 1;
        }
        return $count;
    }

    private function reject(Request $request, string $message, int $status = 413): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], $status);
        }

        abort($status, $message);
    }
}