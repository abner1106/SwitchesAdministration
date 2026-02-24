// ===== MATRIZ DE CÓDIGO ANIMADO =====
function createMatrixEffect() {
    const matrixBg = document.querySelector('.matrix-bg');
    if (!matrixBg) return;

    const characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*()_+{}[]|:;<>,.?/~`';

    for (let i = 0; i < 50; i++) {
        const line = document.createElement('div');
        line.className = 'matrix-line';

        const left = Math.random() * 100;
        const duration = Math.random() * 20 + 10;
        const delay = Math.random() * 10;

        let text = '';
        const length = Math.floor(Math.random() * 20) + 5;
        for (let j = 0; j < length; j++) {
            text += characters[Math.floor(Math.random() * characters.length)];
        }

        line.textContent = text;
        line.style.left = left + '%';
        line.style.animationDuration = duration + 's';
        line.style.animationDelay = delay + 's';
        line.style.fontSize = (Math.random() * 10 + 10) + 'px';

        matrixBg.appendChild(line);
    }
}

// ===== TOGGLE VISIBILIDAD DE CONTRASEÑA =====
function setupPasswordToggle() {
    // Como tu HTML no tiene .password-toggle, esta función no hace nada
    // Pero la mantenemos para no romper el código
}

// ===== VALIDACIÓN EN TIEMPO REAL =====
function setupValidation() {
    const username = document.querySelector('#username');
    const password = document.querySelector('#password');

    if (username && password) {
        const validateField = (field) => {
            if (field.value.length > 0) {
                field.style.borderColor = '#00ff9d';
                field.style.boxShadow = '0 0 20px rgba(0, 255, 157, 0.2)';
            } else {
                field.style.borderColor = 'rgba(0, 255, 157, 0.2)';
                field.style.boxShadow = 'none';
            }
        };

        username.addEventListener('input', () => validateField(username));
        password.addEventListener('input', () => validateField(password));
    }
}

// ===== ANIMACIÓN DE CARGA =====
function showLoading(button) {
    const originalText = button.innerHTML;
    button.innerHTML = '<span class="loading"></span> Verificando...';
    button.disabled = true;
    button.style.opacity = '0.7';
    return originalText;
}

function hideLoading(button, originalText) {
    button.innerHTML = originalText;
    button.disabled = false;
    button.style.opacity = '1';
}

// ===== SANITIZAR INPUTS =====
function sanitizeInput(input) {
    if (!input) return;
    let value = input.value.trim();
    value = value.replace(/[<>'"]/g, '');
    input.value = value;
    return value;
}

// ===== EFECTO DE ESCANEO AL HOVER =====
function setupScanEffect() {
    const loginContainer = document.querySelector('.login-container');

    if (!loginContainer) return;

    loginContainer.addEventListener('mousemove', (e) => {
        const rect = loginContainer.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;

        loginContainer.style.background = `
            radial-gradient(
                circle at ${x}px ${y}px,
                rgba(0, 255, 157, 0.15) 0%,
                rgba(10, 10, 15, 0.95) 50%
            )
        `;
    });

    loginContainer.addEventListener('mouseleave', () => {
        loginContainer.style.background = 'none';
    });
}

// ===== ANIMACIÓN DE ENTRADA =====
function entranceAnimation() {
    const container = document.querySelector('.login-container');
    const logo = document.querySelector('.logo');
    const form = document.querySelector('form');
    const footer = document.querySelector('.footer-text');

    if (!container || !logo || !form) return;

    container.style.opacity = '0';
    container.style.transform = 'scale(0.9)';
    logo.style.opacity = '0';
    logo.style.transform = 'translateY(-20px)';
    form.style.opacity = '0';
    form.style.transform = 'translateY(20px)';
    if (footer) {
        footer.style.opacity = '0';
        footer.style.transform = 'translateY(20px)';
    }

    setTimeout(() => {
        container.style.transition = 'all 0.8s ease';
        container.style.opacity = '1';
        container.style.transform = 'scale(1)';
    }, 100);

    setTimeout(() => {
        logo.style.transition = 'all 0.6s ease';
        logo.style.opacity = '1';
        logo.style.transform = 'translateY(0)';
    }, 400);

    setTimeout(() => {
        form.style.transition = 'all 0.6s ease';
        form.style.opacity = '1';
        form.style.transform = 'translateY(0)';
    }, 600);

    if (footer) {
        setTimeout(() => {
            footer.style.transition = 'all 0.6s ease';
            footer.style.opacity = '1';
            footer.style.transform = 'translateY(0)';
        }, 800);
    }
}

// ===== MANEJAR EL ENVÍO DEL FORMULARIO =====
function handleLogin() {
    const form = document.querySelector('form');

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const loginBtn = document.querySelector('.btn-login');
            const originalText = loginBtn.innerHTML;

            loginBtn.innerHTML = '<span class="loading"></span> Verificando...';
            loginBtn.disabled = true;

            const username = document.querySelector('#username');
            const password = document.querySelector('#password');

            if (username) sanitizeInput(username);

            const formData = new FormData(form);

            try {
                const response = await fetch('login.php', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });

                // Verificar si la respuesta es JSON válido
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('La respuesta no es JSON válido');
                }

                const result = await response.json();

                if (result.success) {
                    showSuccess('Acceso concedido. Redirigiendo...');

                    setTimeout(() => {
                        window.location.href = result.redirect;
                    }, 1000);
                } else {
                    showError(result.message || 'Credenciales inválidas');
                    loginBtn.innerHTML = originalText;
                    loginBtn.disabled = false;
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Error de conexión. Intente nuevamente.');
                loginBtn.innerHTML = originalText;
                loginBtn.disabled = false;
            }
        });
    }
}

// ===== MOSTRAR ERROR =====
function showError(message) {
    const existingMessages = document.querySelectorAll('.mensaje-error, .success-message');
    existingMessages.forEach(msg => msg.remove());

    const form = document.querySelector('form');
    if (!form) return;

    const errorDiv = document.createElement('div');
    errorDiv.className = 'mensaje-error';
    errorDiv.innerHTML = `
        <i class="fas fa-exclamation-circle"></i>
        <span>${message}</span>
    `;

    form.parentNode.insertBefore(errorDiv, form.nextSibling);

    setTimeout(() => {
        if (errorDiv.parentNode) {
            errorDiv.style.opacity = '0';
            errorDiv.style.transition = 'opacity 0.5s ease';
            setTimeout(() => {
                if (errorDiv.parentNode) {
                    errorDiv.remove();
                }
            }, 500);
        }
    }, 5000);
}

// ===== MOSTRAR ÉXITO =====
function showSuccess(message) {
    const existingError = document.querySelector('.mensaje-error');
    if (existingError) {
        existingError.remove();
    }

    const form = document.querySelector('form');
    if (!form) return;

    const successDiv = document.createElement('div');
    successDiv.className = 'success-message';
    successDiv.innerHTML = `
        <i class="fas fa-check-circle"></i>
        <span>${message}</span>
    `;

    form.parentNode.insertBefore(successDiv, form.nextSibling);
}

// ===== INICIALIZACIÓN =====
document.addEventListener('DOMContentLoaded', () => {
    createMatrixEffect();
    setupPasswordToggle();
    setupValidation();
    setupScanEffect();
    entranceAnimation();
    handleLogin();

    console.log('🔐 Sistema de login inicializado');
});

// ===== PREVENIR INYECCIÓN =====
document.addEventListener('paste', (e) => {
    setTimeout(() => {
        const activeElement = document.activeElement;
        if (activeElement && activeElement.tagName === 'INPUT') {
            activeElement.value = activeElement.value.replace(/[<>'"]/g, '');
        }
    }, 0);
});