import { showToast } from './useToasts';

export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);
        showToast('Copied to your clipboard.');
    } catch {
        showToast('Copying is not available here. Select the text and copy it.');
    }
}
