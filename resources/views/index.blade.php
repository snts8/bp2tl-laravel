<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>BP2TL Jakarta Layanan Terpadu</title>
<title>...</title>
@include('partials.favicon')
<meta name="description" content="Layanan terpadu BP2TL Jakarta untuk mengajukan dan melacak pertanyaan seputar transportasi laut, perizinan kapal, dan pelabuhan.">
<link rel="stylesheet" href="{{ asset('css/style.css') }}">
{{-- <link rel="stylesheet" href="{{ asset('css/maskot.css') }}"> --}}
<script>
/* Terapkan tema tersimpan sedini mungkin agar halaman tidak "berkedip"
   dari terang ke gelap saat baru dimuat. */
(function(){
  try{
    var saved = localStorage.getItem('bp2tl-theme');
    var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    document.documentElement.setAttribute('data-theme', saved || (prefersDark ? 'dark' : 'light'));
  }catch(e){}
})();
</script>
</head>
<body>

<header class="site-header">
  <div class="wrap">
    <a href="#beranda" class="brand">
      <span class="logo-group"><img src="{{ asset('img/logo-1.png') }}" alt="Logo Balai Pendidikan dan Pelatihan Transportasi Laut"><img src="{{ asset('img/logo-2.png') }}" alt="Logo Kementerian Perhubungan"><img src="{{ asset('img/logo-3.png') }}" alt="Logo Gunawisista Nimpuna Sistacara"></span>
      <span class="brand-text">
        <strong>BP2TL</strong>
        <span>Layanan Terpadu BP2TL Jakarta</span>
      </span>
    </a>

    <div class="header-right">
      <nav class="main-nav" id="mainNav">
        <ul>
          <li><a href="#beranda">Beranda</a></li>
          <li><a href="#tanya">Tanyakan Pertanyaan</a></li>
          <li><a href="#peta">Peta Lokasi</a></li>
        </ul>
      </nav>

      <button type="button" class="theme-toggle" id="themeToggle" aria-label="Ganti ke mode gelap" aria-pressed="false">
        <svg class="icon-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>
        <svg class="icon-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
      </button>

      <button class="nav-toggle" id="navToggle" aria-label="Buka menu" aria-expanded="false" aria-controls="mainNav">
        <span></span>
      </button>
    </div>
  </div>
</header>

<main>

  <section class="hero" id="beranda">
    <div class="hero-bg" aria-hidden="true">
      <div class="hero-bg-slide active" data-setting-bg="hero_photo_1" style="background-image:url('https://picsum.photos/seed/bp2tl-port1/1600/900');"></div>