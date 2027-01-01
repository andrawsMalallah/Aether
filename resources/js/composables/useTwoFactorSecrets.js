import { computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useOneTimeSecret } from './useOneTimeSecret';
import { route } from '../routes';

// The QR code of a phone that is being added, and new recovery codes. "props" are those of the page:
// setupPending and recoveryCodesReady.
export function useTwoFactorSecrets(props) {
    const page = usePage();
    const { secret, failed, reveal, forget } = useOneTimeSecret(route('account.two-factor.reveal'));
    const setup = computed(() => secret.value.setup);
    const recoveryCodes = computed(() => secret.value.recoveryCodes ?? []);
    // The server shows codes once. When that answer got lost, the next one is empty.
    const recoveryCodesLost = computed(() => secret.value.recoveryCodes?.length === 0);

    // Every answer from the server brings new page data, also when the same page stays open after a form.
    watch(() => page.props, () => {
        if (props.recoveryCodesReady || (props.setupPending && !setup.value)) {
            reveal();
        } else if (!props.setupPending) {
            forget();
        }
    }, { immediate: true, flush: 'post' });

    return { setup, recoveryCodes, recoveryCodesLost, failed, reveal };
}
