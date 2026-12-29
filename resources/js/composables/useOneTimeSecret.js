import { ref, shallowRef } from 'vue';
import { useHttp } from '@inertiajs/vue3';

/**
 * Fetches a secret after its page has opened. It lives only in this component's memory: it is never part of
 * the page data, so it cannot end up in the browser's history.
 */
export function useOneTimeSecret(address) {
    const request = useHttp({});
    const secret = shallowRef({});
    const failed = ref(false);

    async function reveal() {
        failed.value = false;

        try {
            secret.value = await request.post(address);
        } catch {
            failed.value = true;
        }
    }

    function forget() {
        secret.value = {};
        failed.value = false;
    }

    return { secret, failed, reveal, forget };
}
