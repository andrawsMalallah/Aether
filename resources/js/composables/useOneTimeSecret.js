import { ref, shallowRef } from 'vue';
import { useHttp } from '@inertiajs/vue3';

// Fetches a secret after the page opens, so it never reaches page data or browser history.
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
