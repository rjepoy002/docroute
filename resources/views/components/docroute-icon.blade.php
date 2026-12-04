@props(['name' => 'document'])
<svg {{ $attributes->merge(['class' => 'h-5 w-5 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('dashboard') <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/> @break
        @case('users') <circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 15a5 5 0 0 1 3 5"/> @break
        @case('building') <path d="M4 21V3h16v18M2 21h20M9 21v-4h6v4M8 7h1m6 0h1M8 11h1m6 0h1"/> @break
        @case('bell') <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('search') <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/> @break
        @case('filter') <path d="M4 5h16l-6 7v6l-4 2v-8z"/> @break
        @case('refresh') <path d="M20 7v5h-5M4 17v-5h5m10-3a8 8 0 0 0-13-3m-1 9a8 8 0 0 0 13 3"/> @break
        @case('chevron-right') <path d="m9 6 6 6-6 6"/> @break
        @case('arrow-left') <path d="M19 12H5m0 0 6-6m-6 6 6 6"/> @break
        @case('arrow-right') <path d="M5 12h14m0 0-6-6m6 6-6 6"/> @break
        @case('arrow-right-circle') <circle cx="12" cy="12" r="9"/><path d="M8 12h8m0 0-3-3m3 3-3 3"/> @break
        @case('close-circle') <circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/> @break
        @case('double-check') <path d="m3 12 4 4 8-8m-3 8 9-9"/> @break
        @case('file-plus') <path d="M14 2H5v20h14V7zM14 2v5h5M9 14h6m-3-3v6"/> @break
        @case('circle') <circle cx="12" cy="12" r="8"/> @break
        @case('close') <path d="m6 6 12 12M6 18 18 6"/> @break
        @case('logout') <path d="M9 4H4v16h5m6-12 4 4-4 4M8 12h12"/> @break
        @case('incoming') <path d="M12 3v12m-4-4 4 4 4-4M4 14v6h16v-6"/> @break
        @case('outgoing') <path d="M12 15V3m-4 4 4-4 4 4M4 14v6h16v-6"/> @break
        @case('pending') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/> @break
        @case('completed') <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/> @break
        @case('archive') <path d="M3 4h18v5H3zM5 9v11h14V9m-9 4h4"/> @break
        @case('view') <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/> @break
        @case('camera') <path d="M3 6h4l2-3h6l2 3h4v14H3z"/><circle cx="12" cy="13" r="3.5"/> @break
        @case('unlink') <path d="m4 4 16 16M8.5 8.5l-2 2a4 4 0 1 0 5.7 5.7l1-1m2.3-7.7 1-1a4 4 0 0 1 5.7 5.7l-2 2"/> @break
        @default <path d="M14 2H5v20h14V7zM14 2v5h5M8 12h8M8 16h6"/>
    @endswitch
</svg>
