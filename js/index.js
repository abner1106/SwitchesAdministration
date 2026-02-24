// ===== PARTÍCULAS ANIMADAS =====
function createParticles() {
    const particlesContainer = document.getElementById('particles');
    const numberOfParticles = 50;

    for (let i = 0; i < numberOfParticles; i++) {
        const particle = document.createElement('div');
        particle.className = 'particle';

        const left = Math.random() * 100;
        const size = Math.random() * 4 + 1;
        const duration = Math.random() * 20 + 10;
        const delay = Math.random() * 10;

        // Colores aleatorios entre los de la marca
        const colors = ['#00ff9d', '#0066ff', '#ff00aa', '#ffffff'];
        const color = colors[Math.floor(Math.random() * colors.length)];

        particle.style.left = left + '%';
        particle.style.width = size + 'px';
        particle.style.height = size + 'px';
        particle.style.background = color;
        particle.style.animation = `particleFloat ${duration}s linear ${delay}s infinite`;
        particle.style.boxShadow = `0 0 10px ${color}`;

        particlesContainer.appendChild(particle);
    }
}

function typeWriterEffect() {
    const title = document.querySelector('.welcome-title');
    const originalHTML = title.innerHTML;

    setInterval(() => {
        if (Math.random() < 0.1) { // 10% de probabilidad cada segundo
            title.style.transform = `skew(${Math.random() * 10 - 5}deg)`;
            title.style.textShadow = `
                ${Math.random() * 10 - 5}px ${Math.random() * 10 - 5}px ${Math.random() * 20}px #00ff9d,
                ${Math.random() * 10 - 5}px ${Math.random() * 10 - 5}px ${Math.random() * 20}px #0066ff
            `;

            setTimeout(() => {
                title.style.transform = 'skew(0deg)';
                title.style.textShadow = 'none';
            }, 100);
        }
    }, 1000);
}

function mouseGlowEffect() {
    const card = document.querySelector('.welcome-card');

    document.addEventListener('mousemove', (e) => {
        const rect = card.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;

        if (
            x >= -50 && x <= rect.width + 50 &&
            y >= -50 && y <= rect.height + 50
        ) {
            card.style.background = `
                radial-gradient(
                    circle at ${x}px ${y}px,
                    rgba(0, 255, 157, 0.15) 0%,
                    rgba(10, 10, 15, 0.95) 50%
                )
            `;
        } else {
            card.style.background = 'rgba(10, 10, 15, 0.7)';
        }
    });
}

function entranceAnimation() {
    const card = document.querySelector('.welcome-card');
    const logo = document.querySelector('.logo');
    const title = document.querySelector('.welcome-title');
    const description = document.querySelector('.welcome-description');
    const button = document.querySelector('.btn-access');
    const techIcons = document.querySelectorAll('.tech-icon');

    // Resetear estilos iniciales
    card.style.opacity = '0';
    card.style.transform = 'scale(0.9)';
    logo.style.opacity = '0';
    logo.style.transform = 'translateY(-30px)';
    title.style.opacity = '0';
    title.style.transform = 'translateX(-30px)';
    description.style.opacity = '0';
    description.style.transform = 'translateX(30px)';
    button.style.opacity = '0';
    button.style.transform = 'translateY(30px)';
    techIcons.forEach(icon => {
        icon.style.opacity = '0';
        icon.style.transform = 'scale(0)';
    });

    // Animar secuencialmente
    setTimeout(() => {
        card.style.transition = 'all 1s ease';
        card.style.opacity = '1';
        card.style.transform = 'scale(1)';
    }, 100);

    setTimeout(() => {
        logo.style.transition = 'all 0.8s ease';
        logo.style.opacity = '1';
        logo.style.transform = 'translateY(0)';
    }, 400);

    setTimeout(() => {
        title.style.transition = 'all 0.8s ease';
        title.style.opacity = '1';
        title.style.transform = 'translateX(0)';
    }, 600);

    setTimeout(() => {
        description.style.transition = 'all 0.8s ease';
        description.style.opacity = '1';
        description.style.transform = 'translateX(0)';
    }, 800);

    setTimeout(() => {
        button.style.transition = 'all 0.8s ease';
        button.style.opacity = '1';
        button.style.transform = 'translateY(0)';
    }, 1000);

    techIcons.forEach((icon, index) => {
        setTimeout(() => {
            icon.style.transition = 'all 0.5s ease';
            icon.style.opacity = '0.3';
            icon.style.transform = 'scale(1)';
        }, 1200 + (index * 100));
    });
}

// ===== INTERACCIÓN CON ICONOS DE TECNOLOGÍA =====
function setupTechInteractions() {
    const techIcons = document.querySelectorAll('.tech-icon');

    techIcons.forEach(icon => {
        icon.addEventListener('mouseenter', function () {
            // Crear pequeño destello
            const glow = document.createElement('div');
            glow.style.position = 'absolute';
            glow.style.width = '100px';
            glow.style.height = '100px';
            glow.style.background = `radial-gradient(circle, ${this.style.color} 0%, transparent 70%)`;
            glow.style.borderRadius = '50%';
            glow.style.pointerEvents = 'none';
            glow.style.zIndex = '-1';
            glow.style.animation = 'pulse 1s ease-out';

            const rect = this.getBoundingClientRect();
            glow.style.left = rect.left + rect.width / 2 - 50 + 'px';
            glow.style.top = rect.top + rect.height / 2 - 50 + 'px';

            document.body.appendChild(glow);

            setTimeout(() => {
                document.body.removeChild(glow);
            }, 1000);
        });
    });
}

// ===== INICIALIZACIÓN =====
document.addEventListener('DOMContentLoaded', () => {
    createParticles();
    typeWriterEffect();
    mouseGlowEffect();
    entranceAnimation();
    setupTechInteractions();

    console.log('🚀 Code Monkeys - Switch Admin iniciado');
    console.log('🐒 ¡Bienvenido al futuro de la administración WISP!');
});

// ===== EFECTO DE RESALTADO AL CARGAR =====
window.addEventListener('load', () => {
    // Pequeño efecto de flash al cargar completamente
    document.body.style.animation = 'flash 1s';

    setTimeout(() => {
        document.body.style.animation = '';
    }, 1000);
});

// Añadir estilo para el flash
const style = document.createElement('style');
style.textContent = `
    @keyframes flash {
        0% { filter: brightness(1); }
        50% { filter: brightness(1.3); }
        100% { filter: brightness(1); }
    }
`;
document.head.appendChild(style);