import { reactive } from 'vue';

let nextId = 0;

/** Shared by every layout, because each page brings its own. */
export const toasts = reactive([]);

export function showToast(message, { tone = 'success', details = [] } = {}) {
    toasts.push({ id: nextId++, message, tone, details });
}

export function removeToast(id) {
    const position = toasts.findIndex((toast) => toast.id === id);

    if (position !== -1) {
        toasts.splice(position, 1);
    }
}

export function clearToasts() {
    toasts.splice(0);
}

export function showStatus(message) {
    if (message) {
        showToast(message);
    }
}

/** Errors belong under their field. A toast appears only when the page has no place for them. */
export function showErrors(errors) {
    // Laravel sends a list of messages for each field.
    const details = Object.values(errors ?? {}).flat();

    if (details.length === 0) {
        return;
    }

    // Forms receive their errors after this event, so look at the page once they are drawn.
    setTimeout(() => {
        if (document.querySelector('.field__error') === null) {
            showToast('There is a problem.', { tone: 'error', details });
        }
    });
}
