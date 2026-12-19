@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi Halaman" class="flex flex-wrap items-center justify-between gap-3">
        {{-- Info jumlah data --}}
        <p class="text-xs text-gray-500">
            Menampilkan
            <span class="font-bold text-gray-900">{{ $paginator->firstItem() ?? 0 }}</span>–<span class="font-bold text-gray-900">{{ $paginator->lastItem() ?? 0 }}</span>
            @if (method_exists($paginator, 'total'))
                dari <span class="font-bold text-gray-900">{{ $paginator->total() }}</span> data
            @endif
        </p>

        {{-- Tombol navigasi halaman --}}
        <div class="flex flex-wrap items-center gap-1.5">
            {{-- Tombol Sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span aria-disabled="true"
                      aria-label="Halaman sebelumnya"
                      class="inline-flex items-center justify-center rounded-xl bg-white border border-gray-200 text-gray-300 cursor-not-allowed"
                      style="min-width: 34px; height: 34px;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}"
                   rel="prev"
                   aria-label="Halaman sebelumnya"
                   class="inline-flex items-center justify-center rounded-xl bg-white border border-[#842529] text-[#842529] hover:bg-[#FAE2E2] shadow-sm transition-all focus:outline-none focus:ring-2 focus:ring-[#842529]"
                   style="min-width: 34px; height: 34px;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                </a>
            @endif

            {{-- Angka halaman --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span aria-disabled="true"
                          class="inline-flex items-center justify-center px-2 text-xs font-semibold text-gray-400"
                          style="min-width: 34px; height: 34px;">
                        {{ $element }}
                    </span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page"
                                  class="inline-flex items-center justify-center px-2.5 rounded-xl bg-[#842529] border border-[#842529] text-white text-xs font-bold shadow-sm"
                                  style="min-width: 34px; height: 34px;">
                                {{ $page }}
                            </span>
                        @else
                            <a href="{{ $url }}"
                               aria-label="Ke halaman {{ $page }}"
                               class="inline-flex items-center justify-center px-2.5 rounded-xl bg-white border border-[#842529] text-[#842529] hover:bg-[#FAE2E2] text-xs font-semibold shadow-sm transition-all focus:outline-none focus:ring-2 focus:ring-[#842529]"
                               style="min-width: 34px; height: 34px;">
                                {{ $page }}
                            </a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Tombol Berikutnya --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}"
                   rel="next"
                   aria-label="Halaman berikutnya"
                   class="inline-flex items-center justify-center rounded-xl bg-white border border-[#842529] text-[#842529] hover:bg-[#FAE2E2] shadow-sm transition-all focus:outline-none focus:ring-2 focus:ring-[#842529]"
                   style="min-width: 34px; height: 34px;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </a>
            @else
                <span aria-disabled="true"
                      aria-label="Halaman berikutnya"
                      class="inline-flex items-center justify-center rounded-xl bg-white border border-gray-200 text-gray-300 cursor-not-allowed"
                      style="min-width: 34px; height: 34px;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </span>
            @endif
        </div>
    </nav>
@endif