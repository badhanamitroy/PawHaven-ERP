import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

type PageModule = {
    default: ComponentType<Record<string, unknown>>;
};

const pageModules = import.meta.glob<PageModule>('./Pages/**/*.tsx');

async function resolvePage(name: string): Promise<ComponentType<Record<string, unknown>>> {
    const normalized = name.replace(/^\/+/, '');
    const targetPath = `./Pages/${normalized}.tsx`;
    const loader = pageModules[targetPath];

    if (!loader) {
        throw new Error(`Inertia page component not found: ${targetPath}`);
    }

    const module = await loader();
    return module.default;
}

createInertiaApp({
    resolve: resolvePage,
    setup({ el, App, props }) {
        createRoot(el).render(
            <StrictMode>
                <App {...props} />
            </StrictMode>,
        );
    },
    progress: {
        color: '#245c45',
    },
});
