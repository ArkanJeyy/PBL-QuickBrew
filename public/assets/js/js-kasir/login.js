/**
 * QuickBrew - Script Login Kasir
 * Menangani interaksi pada halaman login (mis. toggle lihat password)
 */
document.addEventListener('DOMContentLoaded', function () {
    const togglePassword = document.getElementById('togglePassword');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');
    const eyeIcon = document.getElementById('eyeIcon');
    const eyeOffIcon = document.getElementById('eyeOffIcon');
    const rememberCheckbox = document.getElementById('rememberMe');
    const loginForm = document.querySelector('.login-card form');
    const loginAlertError = document.getElementById('loginAlertError') || document.querySelector('.login-alert-error');
    const REMEMBER_KEY = 'quickbrew_remember_username';
    let alertFadeTimerId = null;
    let alertHideTimerId = null;

    function startAlertAutoHide() {
        if (alertFadeTimerId) {
            window.clearTimeout(alertFadeTimerId);
            alertFadeTimerId = null;
        }
        if (alertHideTimerId) {
            window.clearTimeout(alertHideTimerId);
            alertHideTimerId = null;
        }

        alertFadeTimerId = window.setTimeout(function () {
            loginAlertError.classList.add('is-hiding');
            alertHideTimerId = window.setTimeout(function () {
                loginAlertError.hidden = true;
            }, 320);
        }, 5000);
    }

    function showLoginError(message) {
        if (!loginAlertError) return;
        loginAlertError.textContent = message;
        loginAlertError.classList.remove('is-hiding');
        loginAlertError.hidden = false;
        startAlertAutoHide();
    }

    if (loginAlertError && !loginAlertError.hidden && loginAlertError.textContent.trim() !== '') {
        startAlertAutoHide();
    }

    // Muat username tersimpan jika "Ingat saya" sebelumnya dicentang
    if (rememberCheckbox && usernameInput) {
        try {
            const savedUsername = window.localStorage.getItem(REMEMBER_KEY);
            if (savedUsername) {
                rememberCheckbox.checked = true;
                if (usernameInput.value.trim() === '') {
                    usernameInput.value = savedUsername;
                    if (passwordInput) {
                        passwordInput.focus();
                    }
                }
            }
        } catch (err) {
            // Abaikan jika browser membatasi akses localStorage
        }

        rememberCheckbox.addEventListener('change', function () {
            if (!rememberCheckbox.checked) {
                try {
                    window.localStorage.removeItem(REMEMBER_KEY);
                } catch (err) {
                    // Abaikan jika browser membatasi akses localStorage
                }
            }
        });
    }

    if (loginForm && usernameInput && passwordInput) {
        const submitBtn = loginForm.querySelector('button[type="submit"]');
        const defaultBtnText = submitBtn ? submitBtn.textContent : 'Masuk';
        const apiLoginUrl = loginForm.getAttribute('data-api-login');
        const kasirUrl = loginForm.getAttribute('data-kasir-url') || '?page=kasir';
        const ownerUrl = loginForm.getAttribute('data-owner-url') || '?page=owner';
        const homeUrl = loginForm.getAttribute('data-home-url') || '?page=home';
        const redirectInput = loginForm.querySelector('input[name="redirect"]');

        function syncRememberStorage(shouldSave, usernameVal) {
            if (!rememberCheckbox) return;
            try {
                if (shouldSave && rememberCheckbox.checked && usernameVal !== '') {
                    window.localStorage.setItem(REMEMBER_KEY, usernameVal);
                } else if (!rememberCheckbox.checked) {
                    window.localStorage.removeItem(REMEMBER_KEY);
                }
            } catch (err) {
                // Abaikan jika browser membatasi akses localStorage
            }
        }

        loginForm.addEventListener('submit', async function (e) {
            const usernameVal = usernameInput.value.trim();
            const passwordVal = passwordInput.value;

            syncRememberStorage(false, usernameVal);

            if (!apiLoginUrl || typeof window.fetch !== 'function') {
                syncRememberStorage(true, usernameVal);
                return;
            }

            e.preventDefault();

            let redirecting = false;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Memproses...';
            }

            try {
                const response = await window.fetch(apiLoginUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        username: usernameVal,
                        password: passwordVal,
                    }),
                });

                const payload = await response.json().catch(function () {
                    return null;
                });

                if (response.ok && payload && payload.success) {
                    syncRememberStorage(true, usernameVal);

                    const role = payload.data && payload.data.role ? payload.data.role : '';
                    const rawRedirect = redirectInput ? redirectInput.value.trim() : '';
                    const isSafeRedirect = ((rawRedirect.startsWith('/') && !rawRedirect.startsWith('//')) || rawRedirect.startsWith('?')) && !/[\r\n\0\\]/.test(rawRedirect);

                    let targetUrl = homeUrl;
                    if (isSafeRedirect) {
                        targetUrl = rawRedirect;
                    } else if (role === 'admin') {
                        targetUrl = ownerUrl;
                    } else if (role === 'kasir') {
                        targetUrl = kasirUrl;
                    }

                    redirecting = true;
                    window.location.href = targetUrl;
                    return;
                }

                const errorMessage = (payload && payload.message) ? payload.message : 'Username atau password salah.';
                showLoginError(errorMessage);
                passwordInput.focus();
                passwordInput.select();
            } catch (err) {
                showLoginError('Gagal terhubung ke server. Silakan coba lagi.');
            } finally {
                if (!redirecting && submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = defaultBtnText;
                }
            }
        });
    }

    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function () {
            const isPassword = passwordInput.getAttribute('type') === 'password';

            // Ubah tipe input
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
            togglePassword.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
            togglePassword.setAttribute('aria-label', isPassword ? 'Sembunyikan password' : 'Lihat password');

            // Ganti icon mata terbuka / tertutup
            if (eyeIcon && eyeOffIcon) {
                if (isPassword) {
                    eyeIcon.style.display = 'none';
                    eyeOffIcon.style.display = 'block';
                } else {
                    eyeIcon.style.display = 'block';
                    eyeOffIcon.style.display = 'none';
                }
            }
        });
    }
});
