<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">

    <title>Masuk · {{ config('app.name', 'SIM Klinik Avicena') }}</title>

    @vite(['resources/css/adminlte.css', 'resources/js/adminlte.js'])

    {{-- Gaya hanya halaman ini, senada landing (hijau tua + emas).
         Serif memakai tumpukan font sistem agar aman tanpa unduhan font eksternal (LAN offline). --}}
    <style>
        /* AdminLTE menjadikan .login-page flex-center; matikan agar split-screen mengisi lebar layar. */
        .login-page {
            display: block;
        }

        .login-brand {
            --gold: #C9A86A;
            --gold-soft: #E7CE9A;

            background-image: radial-gradient(55rem 30rem at 12% 8%, rgba(201, 168, 106, .16), transparent 60%),
                linear-gradient(180deg, rgba(5, 30, 22, .62) 0%, rgba(9, 45, 34, .18) 42%, rgba(5, 30, 22, .9) 100%),
                url('{{ asset('img/hero-radiologi.jpg') }}');
            background-size: cover;
            background-position: 72% center;
            min-height: 34vh;
        }

        @media (min-width: 992px) {
            .login-brand {
                min-height: auto;
            }
        }

        .login-brand .brand-badge {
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

        .login-brand .eyebrow {
            display: flex;
            align-items: center;
            gap: .85rem;
            color: var(--gold-soft);
            letter-spacing: .32em;
            font-size: .78rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .login-brand .eyebrow::before {
            content: "";
            width: 2.75rem;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--gold));
        }

        .login-brand .headline {
            font-family: Georgia, 'Times New Roman', serif;
            font-size: clamp(2rem, 4.5vw, 3.4rem);
            line-height: 1.08;
            letter-spacing: -.015em;
            font-weight: 600;
            text-shadow: 0 2px 24px rgba(0, 0, 0, .35);
        }

        .login-panel {
            background-color: #fff;
            color: #14342A;
        }

        .login-panel .login-heading {
            font-family: Georgia, 'Times New Roman', serif;
            letter-spacing: -.01em;
        }

        .login-panel .form-label {
            font-size: .85rem;
            font-weight: 600;
        }

        .login-panel .input-group-text {
            background-color: #fff;
            border-color: #E0D7C3;
            color: #96793F;
        }

        .login-panel .form-control {
            border-color: #E0D7C3;
            padding: .8rem 1rem;
        }

        .login-panel .form-control:focus {
            border-color: var(--gold, #C9A86A);
            box-shadow: 0 0 0 .25rem rgba(201, 168, 106, .25);
        }

        .login-panel .form-check-input {
            border-color: #B9AC8C;
        }

        .login-panel .form-check-input:checked {
            background-color: #0B3D2E;
            border-color: #0B3D2E;
        }

        .login-panel .btn-gold {
            background: linear-gradient(180deg, #12523D, #0B3D2E);
            border: 0;
            border-radius: 999px;
            color: #F5EBD2;
            letter-spacing: .02em;
            font-weight: 600;
            box-shadow: 0 .75rem 1.75rem rgba(11, 61, 46, .22);
            transition: filter .15s ease, transform .15s ease;
        }

        .login-panel .btn-gold:hover,
        .login-panel .btn-gold:focus {
            color: #F5EBD2;
            filter: brightness(1.12);
            transform: translateY(-1px);
        }

        .login-panel a:focus-visible,
        .login-panel button:focus-visible {
            outline: 2px solid #96793F;
            outline-offset: 3px;
        }

        @keyframes login-up {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-page .rise {
            animation: login-up .8s cubic-bezier(.22, 1, .36, 1) both;
        }

        .login-page .rise-1 { animation-delay: .05s; }
        .login-page .rise-2 { animation-delay: .15s; }
        .login-page .rise-3 { animation-delay: .25s; }

        @media (prefers-reduced-motion: reduce) {
            .login-page .rise {
                animation: none;
            }

            .login-page .btn {
                transition: none;
            }
        }
    </style>
</head>

<body class="login-page min-vh-100">
    <div class="row g-0 min-vh-100">

        <section class="col-lg-6 login-brand d-flex flex-column justify-content-between text-white p-4 p-lg-5">
            <header class="d-flex align-items-center gap-3 rise rise-1">
                <span class="brand-badge" aria-hidden="true"><i class="bi bi-heart-pulse fs-5"></i></span>
                <span class="fw-light fs-5">{{ config('app.name', 'SIM Klinik Avicena') }}</span>
            </header>

            <div class="rise rise-2">
                <p class="eyebrow mb-3">Klinik &amp; Apotek · Jombang</p>
                <h1 class="headline mb-3">{{ config('app.name', 'SIM Klinik Avicena') }}</h1>
                <p class="mb-0" style="opacity: .88;">
                    Penyakit dalam, radiologi, laboratorium, dan apotek dalam satu tempat di Jombang.
                </p>
            </div>
        </section>

        <main class="col-lg-6 login-panel d-flex flex-column">
            <div class="flex-grow-1 d-flex align-items-center">
            <div class="w-100 px-4 px-md-5 py-5 mx-auto rise rise-3" style="max-width: 28rem;">
                <h2 class="login-heading fw-semibold mb-1">Masuk</h2>
                <p class="text-secondary mb-4">Masuk untuk memulai sesi Anda</p>

                <form method="POST" action="{{ route('login.attempt') }}" novalidate>
                    @csrf

                    @error('username')
                        <div class="alert alert-danger py-2 rounded-3" role="alert">{{ $message }}</div>
                    @enderror

                    <div class="mb-3">
                        <label class="form-label" for="username">Nama Pengguna</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
                            <input type="text" id="username" name="username" value="{{ old('username') }}"
                                class="form-control {{ $errors->has('username') ? 'is-invalid' : '' }}"
                                placeholder="Nama Pengguna" required autofocus autocomplete="username">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password">Kata Sandi</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock" aria-hidden="true"></i></span>
                            <input type="password" id="password" name="password" class="form-control"
                                placeholder="Kata Sandi" required autocomplete="current-password">
                        </div>
                    </div>

                    <div class="form-check mb-4">
                        <input type="checkbox" name="ingat" value="1" class="form-check-input" id="ingat">
                        <label class="form-check-label" for="ingat">Ingat saya</label>
                    </div>

                    <button type="submit" class="btn btn-gold btn-lg w-100">
                        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Masuk
                    </button>
                </form>

            </div>
            </div>

            <p class="small text-secondary text-center pb-4 px-4 mb-0">
                &copy; {{ date('Y') }} {{ config('app.name', 'SIM Klinik Avicena') }}
            </p>
        </main>

    </div>
</body>

</html>
