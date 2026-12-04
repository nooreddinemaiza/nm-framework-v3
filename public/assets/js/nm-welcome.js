(() => {
    const cards = Array.from(document.querySelectorAll('[data-service-card]'));
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (prefersReducedMotion || cards.length === 0) {
        return;
    }

    const services = [
        {
            icon: '↗',
            label: 'ROUTING',
            title: 'Routes & middleware',
            description: 'Un routage expressif avec groupes, contrôleurs, middleware et cache.',
        },
        {
            icon: '⌘',
            label: 'CONTAINER',
            title: 'Injection de dépendances',
            description: 'Un conteneur clair et des service providers pour composer l’application.',
        },
        {
            icon: '▤',
            label: 'DATABASE',
            title: 'Base de données',
            description: 'Query builder, migrations et support MySQL, PostgreSQL et SQLite.',
        },
        {
            icon: '◈',
            label: 'SECURITY',
            title: 'Auth & autorisations',
            description: 'Sessions, tokens, JWT, 2FA, gates et policies pour sécuriser les accès.',
        },
        {
            icon: '▧',
            label: 'VIEW ENGINE',
            title: 'Vues composables',
            description: 'Layouts, composants, partials, assets et cache de templates.',
        },
        {
            icon: '⌁',
            label: 'SERVICE REGISTRY',
            title: 'Services indépendants',
            description: 'Découverte et gestion de modules installables, sans dépendance Composer.',
        },
        {
            icon: '↻',
            label: 'EVENTS & QUEUES',
            title: 'Tâches en arrière-plan',
            description: 'Queues, workers et événements pour découpler les traitements.',
        },
        {
            icon: '⌁',
            label: 'REALTIME',
            title: 'WebSocket intégré',
            description: 'Des échanges temps réel servis par un processus WebSocket dédié.',
        },
        {
            icon: '◎',
            label: 'APPLICATION CORE',
            title: 'Cache & configuration',
            description: 'Environnement, cache fichier, validation et traduction au même endroit.',
        },
    ];

    const visible = new Set(cards.map((card) => Number(card.dataset.serviceIndex)));
    const reserved = new Set();

    const rotateCard = (card) => {
        const delay = 2600 + Math.random() * 5200;

        window.setTimeout(() => {
            const available = services
                .map((service, index) => index)
                .filter((index) => !visible.has(index) && !reserved.has(index));

            if (available.length === 0) {
                rotateCard(card);
                return;
            }

            const previousIndex = Number(card.dataset.serviceIndex);
            const nextIndex = available[Math.floor(Math.random() * available.length)];
            const nextService = services[nextIndex];
            const transitionTime = 320;

            reserved.add(nextIndex);
            card.classList.add('opacity-0', 'translate-y-1');

            window.setTimeout(() => {
                visible.delete(previousIndex);
                visible.add(nextIndex);
                reserved.delete(nextIndex);
                card.dataset.serviceIndex = String(nextIndex);
                card.querySelector('[data-service-icon]').textContent = nextService.icon;
                card.querySelector('[data-service-number]').textContent = String(nextIndex + 1).padStart(2, '0');
                card.querySelector('[data-service-label]').textContent = nextService.label;
                card.querySelector('[data-service-title]').textContent = nextService.title;
                card.querySelector('[data-service-description]').textContent = nextService.description;
                card.classList.remove('opacity-0', 'translate-y-1');
                rotateCard(card);
            }, transitionTime);
        }, delay + Math.random() * 2400);
    };

    cards.forEach(rotateCard);
})();
