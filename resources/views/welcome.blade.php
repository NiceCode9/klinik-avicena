<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Klinik & Apotek Avicena Farma, Jl. Dr. Sutomo No. 60 dan No. 80, Jombang. Layanan penyakit dalam, radiologi, laboratorium, dan apotek. Senin-Sabtu 06.30-20.00 WIB.">

    <title>{{ config('app.name', 'SIM Klinik Avicena') }}</title>

    @vite(['resources/css/adminlte.css', 'resources/js/adminlte.js'])

    {{-- Terpasang di sini, bukan di adminlte.css: hanya halaman publik ini yang memakai foto latar.
         Serif memakai tumpukan font sistem agar tetap tampil bagus tanpa unduhan font eksternal (LAN offline). --}}
    <style>
        .welcome {
            --gold: #C9A86A;
            --gold-soft: #E7CE9A;

            background-image: radial-gradient(55rem 30rem at 12% 8%, rgba(201, 168, 106, .16), transparent 60%),
                linear-gradient(102deg, rgba(5, 30, 22, .97) 0%, rgba(9, 45, 34, .9) 44%, rgba(9, 45, 34, .66) 74%, rgba(9, 45, 34, .5) 100%),
                url('{{ asset('img/hero-radiologi.jpg') }}');
            background-size: cover;
            background-position: 68% center;
        }

        .welcome .brand-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.6rem;
            height: 2.6rem;
            border: 1px solid rgba(201, 168, 106, .55);
            border-radius: 50%;
            color: var(--gold-soft);
            background: rgba(255, 255, 255, .06);
            backdrop-filter: blur(8px);
        }

        .welcome .eyebrow {
            display: flex;
            align-items: center;
            gap: .85rem;
            color: var(--gold-soft);
            letter-spacing: .32em;
            font-size: .8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .welcome .eyebrow::before {
            content: "";
            width: 2.75rem;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--gold));
        }

        .welcome .headline {
            font-family: Georgia, 'Times New Roman', serif;
            font-size: clamp(2.8rem, 6.5vw, 4.9rem);
            line-height: 1.04;
            letter-spacing: -.015em;
            font-weight: 600;
        }

        .welcome .lead-copy {
            max-width: 34rem;
            font-size: 1.15rem;
        }

        .welcome .service-chip {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .5rem 1rem;
            border: 1px solid rgba(231, 206, 154, .35);
            border-radius: 999px;
            background: rgba(255, 255, 255, .07);
            backdrop-filter: blur(8px);
            color: #fff;
            font-size: .9rem;
        }

        .welcome .service-chip::before {
            content: "";
            width: .4rem;
            height: .4rem;
            border-radius: 50%;
            background: var(--gold);
        }

        .welcome .btn-gold {
            background: linear-gradient(180deg, #E2C98E, var(--gold));
            border: 0;
            border-radius: 999px;
            color: #0B3D2E;
            font-weight: 600;
            box-shadow: 0 .75rem 1.75rem rgba(0, 0, 0, .25);
            transition: filter .15s ease, transform .15s ease;
        }

        .welcome .btn-gold:hover,
        .welcome .btn-gold:focus {
            color: #0B3D2E;
            filter: brightness(1.05);
            transform: translateY(-1px);
        }

        .welcome .btn-outline-glass {
            border: 1px solid rgba(255, 255, 255, .45);
            border-radius: 999px;
            background: rgba(255, 255, 255, .06);
            backdrop-filter: blur(8px);
            transition: background-color .15s ease, transform .15s ease;
        }

        .welcome .btn-outline-glass:hover,
        .welcome .btn-outline-glass:focus {
            background: rgba(255, 255, 255, .14);
            color: #fff;
            transform: translateY(-1px);
        }

        .welcome .info-strip {
            background: rgba(6, 32, 24, .8);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(231, 206, 154, .22);
            box-shadow: 0 1.5rem 3rem rgba(0, 0, 0, .35);
        }

        .welcome .info-item i {
            color: var(--gold);
        }

        .welcome .info-label {
            color: var(--gold-soft);
            letter-spacing: .18em;
            text-transform: uppercase;
            font-size: .72rem;
            font-weight: 600;
        }

        @media (min-width: 768px) {
            .welcome .info-item + .info-item {
                border-left: 1px solid rgba(255, 255, 255, .12);
            }
        }

        @keyframes welcome-up {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .welcome .rise {
            animation: welcome-up .85s cubic-bezier(.22, 1, .36, 1) both;
        }

        .welcome .rise-1 { animation-delay: .05s; }
        .welcome .rise-2 { animation-delay: .15s; }
        .welcome .rise-3 { animation-delay: .25s; }
        .welcome .rise-4 { animation-delay: .35s; }
        .welcome .rise-5 { animation-delay: .45s; }

        .welcome a:focus-visible {
            outline: 2px solid var(--gold-soft);
            outline-offset: 3px;
        }

        @media (max-width: 575.98px) {
            .welcome {
                /* Di layar sempit teks memenuhi lebar: permukaan kiri-pekat tetap jadi latar mayoritas. */
                background-position: center;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .welcome .rise {
                animation: none;
            }

            .welcome .btn {
                transition: none;
            }
        }
    </style>
</head>

<body class="welcome min-vh-100 d-flex flex-column">
    <div class="container d-flex flex-column flex-grow-1 py-4 py-md-5">

        <header class="d-flex align-items-center gap-3 text-white rise rise-1">
            <span class="brand-badge" aria-hidden="true"><i class="bi bi-heart-pulse fs-5"></i></span>
            <span class="fw-light fs-5">{{ config('app.name', 'SIM Klinik Avicena') }}</span>
        </header>

        <main class="row flex-grow-1 align-items-center py-5">
            <div class="col-12 col-md-10 col-lg-8">
                <p class="eyebrow mb-3 rise rise-2">
                    Klinik &amp; Apotek · Jombang
                </p>
                <h1 class="headline text-white mb-4 rise rise-2">{{ config('app.name', 'SIM Klinik Avicena') }}</h1>
                <p class="lead-copy text-white mb-4 rise rise-3" style="opacity: .88;">
                    Konsultasi, pemeriksaan laboratorium, dan apotek dalam satu tempat — untuk keluarga di Jombang.
                </p>

                <ul class="d-flex flex-wrap gap-2 list-unstyled mb-5 rise rise-4" aria-label="Layanan">
                    <li class="service-chip">Penyakit Dalam</li>
                    <li class="service-chip">Radiologi</li>
                    <li class="service-chip">Laboratorium</li>
                    <li class="service-chip">Apotek</li>
                </ul>

                <div class="d-flex flex-wrap gap-3 rise rise-5">
                    @auth
                        <a class="btn btn-gold btn-lg px-4" href="{{ route('dashboard') }}">Buka Aplikasi</a>
                    @endauth
                    @guest
                        <a class="btn btn-gold btn-lg px-4" href="{{ route('login') }}">Masuk ke Sistem</a>
                    @endguest
                    <a class="btn btn-outline-glass btn-lg px-4 text-white d-flex align-items-center gap-2"
                        href="tel:+62321866509">
                        <i class="bi bi-telephone" aria-hidden="true"></i>Hubungi Kami
                    </a>
                </div>
            </div>
        </main>

        <footer class="info-strip text-white rounded-4 rise rise-5">
            <div class="container-fluid">
                <div class="row row-cols-1 row-cols-md-3 py-4 px-2 px-md-3">
                    <div class="col info-item py-2 py-md-0">
                        <div class="d-flex gap-3">
                            <i class="bi bi-geo-alt fs-5" aria-hidden="true"></i>
                            <p class="small mb-0">
                                <span class="info-label d-block mb-1">Alamat</span>
                                <span style="opacity: .85;">Jl. Dr. Sutomo No. 60 &amp; No. 80, Jombatan,
                                    Kec. Jombang, Jawa Timur 61419</span>
                            </p>
                        </div>
                    </div>
                    <div class="col info-item py-2 py-md-0">
                        <div class="d-flex gap-3">
                            <i class="bi bi-telephone fs-5" aria-hidden="true"></i>
                            <p class="small mb-0">
                                <span class="info-label d-block mb-1">Telepon</span>
                                <span style="opacity: .85;">+62 321 866509<br>+62 821-4335-3791</span>
                            </p>
                        </div>
                    </div>
                    <div class="col info-item py-2 py-md-0">
                        <div class="d-flex gap-3">
                            <i class="bi bi-clock fs-5" aria-hidden="true"></i>
                            <p class="small mb-0">
                                <span class="info-label d-block mb-1">Jam Apotek</span>
                                <span style="opacity: .85;">Senin-Sabtu 06.30-20.00 WIB<br>Minggu tutup</span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="container-fluid px-4 pb-3" style="border-top: 1px solid rgba(255, 255, 255, .1);">
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
                    <p class="small mb-0" style="opacity: .75;">
                        &copy; {{ date('Y') }} {{ config('app.name', 'SIM Klinik Avicena') }}
                    </p>
                    <p class="small mb-0" style="opacity: .75;">
                        Foto oleh
                        <a class="text-white text-decoration-underline" href="https://www.pexels.com/photo/photo-of-ct-scanner-7089024/" target="_blank"
                            rel="noopener">Pexels</a>
                    </p>
                </div>
            </div>
        </footer>

    </div>
</body>

</html>
