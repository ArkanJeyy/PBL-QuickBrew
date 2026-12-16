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
    const REMEMBER_KEY = 'quickbrew_remember_username';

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

    if (loginForm && rememberCheckbox && usernameInput) {
        loginForm.addEventListener('submit', function () {
            try {
                const usernameVal = usernameInput.value.trim();
                if (rememberCheckbox.checked && usernameVal !== '') {
                    window.localStorage.setItem(REMEMBER_KEY, usernameVal);
                } else {
                    window.localStorage.removeItem(REMEMBER_KEY);
                }
            } catch (err) {
                // Abaikan jika browser membatasi akses localStorage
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
