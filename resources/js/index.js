// Client for ziraphp/impulse. It mounts the Vue page component named by the
// server, then turns clicks on <ZiraLink> into JSON visits that swap the page
// without a full reload.
//
//     import { createZiraApp } from '../../vendor/ziraphp/impulse/resources/js/index.js';
//
//     const pages = import.meta.glob('./Pages/**/*.vue');
//
//     createZiraApp({
//         resolve: (name) => pages[`./Pages/${name}.vue`](),
//     });
import { createApp, defineComponent, h, inject, markRaw, nextTick, ref } from 'vue';

/** Sent on every visit; the server answers with the page object as JSON. */
export const IMPULSE_HEADER = 'X-Zira-Impulse';

/** On a 409 response, the URL to load with a full page load. */
export const LOCATION_HEADER = 'X-Zira-Location';

const PAGE_KEY = 'ziraPage';
const VISIT_KEY = 'ziraVisit';

/** The current page object ({ component, props, url }) as a ref. */
export function useZiraPage() {
    return inject(PAGE_KEY);
}

/** The visit(url, { replace, preserveScroll }) function. */
export function useZiraVisit() {
    return inject(VISIT_KEY);
}

/**
 * A link that visits its href without a full reload. Clicks with a modifier
 * key, links that open elsewhere and links to other sites behave normally.
 */
export const ZiraLink = defineComponent({
    name: 'ZiraLink',
    props: {
        href: { type: String, required: true },
        replace: { type: Boolean, default: false },
        preserveScroll: { type: Boolean, default: false },
    },
    setup(props, { slots, attrs }) {
        const visit = inject(VISIT_KEY);

        function navigate(event) {
            if (event.defaultPrevented || event.button !== 0) return;
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            if ((attrs.target && attrs.target !== '_self') || attrs.download !== undefined) return;
            if (new URL(props.href, window.location.href).origin !== window.location.origin) return;

            event.preventDefault();
            visit(props.href, { replace: props.replace, preserveScroll: props.preserveScroll })
                .catch(() => window.location.assign(props.href));
        }

        return () => h('a', { href: props.href, onClick: navigate }, slots.default?.());
    },
});

/**
 * Mount the app on the element the server rendered.
 *
 * @param {object} options
 * @param {(name: string) => object|Promise<object>} options.resolve
 *     Returns the page component (or a module with a default export) for a name such as "Users/Index".
 * @param {string} [options.id='zira-app'] The mount element's id.
 * @param {(app: import('vue').App) => void} [options.setup] Called before mounting, to add plugins.
 * @param {(page: object, context: { initial: boolean }) => void|Promise<void>} [options.onPage]
 *     Called after each page is shown, including the first.
 * @returns {Promise<{ app: import('vue').App, visit: Function, page: import('vue').Ref }>}
 */
export async function createZiraApp({ resolve, id = 'zira-app', setup, onPage } = {}) {
    if (typeof resolve !== 'function') throw new Error('createZiraApp() needs a resolve(name) function.');

    const root = document.getElementById(id);
    if (!root) throw new Error(`The #${id} mount element is missing.`);

    const initialPage = JSON.parse(root.dataset.page);
    const page = ref(initialPage);
    const component = ref(null);
    let lastVisit = 0;

    async function resolveComponent(name) {
        const resolved = await resolve(name);
        if (!resolved) throw new Error(`Page component not found: ${name}`);

        return markRaw(resolved.default ?? resolved);
    }

    async function setPage(next, { replace = false, preserveScroll = false } = {}) {
        component.value = await resolveComponent(next.component);
        page.value = next;
        if (next.url) window.history[replace ? 'replaceState' : 'pushState'](next, '', next.url);
        await nextTick();
        if (!replace && !preserveScroll) window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
        await onPage?.(next, { initial: false });
    }

    async function visit(url, { replace = false, preserveScroll = false } = {}) {
        const visitId = ++lastVisit;
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                [IMPULSE_HEADER]: 'true',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.status === 409 && response.headers.has(LOCATION_HEADER)) {
            window.location.assign(response.headers.get(LOCATION_HEADER));
            return;
        }
        if (!response.ok || response.headers.get(IMPULSE_HEADER) !== 'true') {
            window.location.assign(url);
            return;
        }

        const next = await response.json();
        // A newer visit started while this one was loading; let it win.
        if (visitId !== lastVisit) return;
        await setPage(next, { replace, preserveScroll });
    }

    window.addEventListener('popstate', (event) => {
        const action = event.state?.component
            ? setPage(event.state, { replace: true })
            : visit(window.location.href, { replace: true });
        action.catch(() => window.location.reload());
    });

    const app = createApp({
        render: () => (component.value ? h(component.value, page.value.props) : null),
    });
    app.provide(VISIT_KEY, visit);
    app.provide(PAGE_KEY, page);
    app.component('ZiraLink', ZiraLink);
    setup?.(app);

    component.value = await resolveComponent(initialPage.component);
    window.history.replaceState(initialPage, '', initialPage.url);
    app.mount(root);
    await onPage?.(initialPage, { initial: true });

    return { app, visit, page };
}
