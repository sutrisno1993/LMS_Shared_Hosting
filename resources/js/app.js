import './bootstrap';
import '../css/app.css';

import { createApp, h, Fragment } from 'vue';
import ThemeToggle from './Components/ThemeToggle.vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

const appName = import.meta.env.VITE_APP_NAME || 'LMS SMK 11 Maret';

createInertiaApp({
    title: (title) => `${title} — ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue')
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(Fragment, null, [h(App, props), h(ThemeToggle)]) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#4F46E5',
        showSpinner: true,
    },
});

router.on('success', () => {
    if (window.MathJax && typeof window.MathJax.typesetPromise === 'function') {
        setTimeout(() => {
            window.MathJax.typesetPromise().catch((err) => console.log(err));
        }, 100);
    }
});
