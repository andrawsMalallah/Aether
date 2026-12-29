import { router, useForm } from '@inertiajs/vue3';
import { route } from '../routes';

/** Makes saved pages unreadable first, so the Back button cannot show them after signing out. */
export function useSignOut() {
    const form = useForm({});

    return {
        form,
        signOut() {
            router.clearHistory();
            form.post(route('logout'));
        },
    };
}
