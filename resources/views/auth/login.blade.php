<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0">
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('assets/img/favicon.ico') }}">
    <title>Sign in | OpsCore</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/fontawesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <style>
        .account-logo .opscore-wordmark {
            color: #fff;
            display: inline-block;
            font-size: 30px;
            font-weight: 700;
            letter-spacing: .04em;
            line-height: 1;
        }
    </style>
</head>
<body>
    <div class="main-wrapper account-wrapper bg-wrapper">
        <div class="account-page">
            <div class="account-center">
                <div class="account-logo">
                    <a class="opscore-wordmark" href="{{ url('/') }}">OpsCore</a>
                </div>
                <div class="account-box">
                    <div class="login-header">
                        <h3>Let's Get Started</h3>
                        <p>Sign in to continue to OpsCore</p>
                    </div>

                    <form id="login-form" action="{{ route('login.store') }}" method="POST" class="form-signin" novalidate>
                        @csrf

                        <div class="form-group">
                            <input type="email" name="email" value="{{ old('email') }}" autofocus autocomplete="email"
                                class="form-control @error('email') is-invalid @enderror" placeholder="Email address" required>
                            <span class="profile-views"><img src="{{ asset('assets/img/icon/lock-icon-01.svg') }}" alt=""></span>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-group">
                            <input type="password" name="password" autocomplete="current-password"
                                class="form-control @error('password') is-invalid @enderror" placeholder="Password" required>
                            <span class="profile-views"><img src="{{ asset('assets/img/icon/lock-icon-02.svg') }}" alt=""></span>
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="forgotpass">
                            <div class="remember-me">
                                <label class="custom_check me-2 mb-0 d-inline-flex remember-me">Remember me
                                    <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                                    <span class="checkmark"></span>
                                </label>
                            </div>
                        </div>

                        <div class="form-group text-center">
                            <button type="submit" class="btn btn-primary account-btn">Sign In <i class="fas fa-arrow-right ms-1"></i></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="sidebar-overlay" data-reff=""></div>
    <script src="{{ asset('assets/js/jquery-3.6.0.min.js') }}"></script>
    <script src="{{ asset('assets/js/popper.min.js') }}"></script>
    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/sweetalert/sweetalert2.all.min.js') }}"></script>
    <script src="{{ asset('assets/js/jquery.slimscroll.js') }}"></script>
    <script src="{{ asset('assets/js/app.js') }}"></script>
    <script>
        const loginErrors = @json($errors->all());
        const loginAlert = @json(session('swal'));

        if (loginErrors.length) {
            Swal.fire({
                icon: 'error',
                title: 'Unable to sign in',
                text: loginErrors.join(' '),
                confirmButtonColor: '#2f55d4',
            });
        } else if (loginAlert) {
            Swal.fire({ confirmButtonColor: '#2f55d4', ...loginAlert });
        }

        document.getElementById('login-form').addEventListener('submit', (event) => {
            const email = event.currentTarget.elements.email.value.trim();
            const password = event.currentTarget.elements.password.value;

            if (!email || !password) {
                event.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Email and password are required',
                    text: 'Enter your login details to continue.',
                    confirmButtonColor: '#2f55d4',
                });
                return;
            }

            Swal.fire({
                title: 'Signing in…',
                text: 'Please wait a moment.',
                allowEscapeKey: false,
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading(),
            });
        });
    </script>
</body>
</html>
