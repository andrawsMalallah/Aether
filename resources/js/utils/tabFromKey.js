/**
 * The position of the tab a key leads to, or undefined for any other key. The arrow keys go round at the ends,
 * as screen reader and keyboard users expect of a tab list. A list from top to bottom uses up and down.
 */
export function tabFromKey(key, index, count, { vertical = false } = {}) {
    const last = count - 1;

    return {
        [vertical ? 'ArrowDown' : 'ArrowRight']: index === last ? 0 : index + 1,
        [vertical ? 'ArrowUp' : 'ArrowLeft']: index === 0 ? last : index - 1,
        Home: 0,
        End: last,
    }[key];
}
