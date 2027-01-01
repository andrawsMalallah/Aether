// The tab a key leads to, or undefined. Arrows wrap; a vertical list uses up and down.
export function tabFromKey(key, index, count, { vertical = false } = {}) {
    const last = count - 1;

    return {
        [vertical ? 'ArrowDown' : 'ArrowRight']: index === last ? 0 : index + 1,
        [vertical ? 'ArrowUp' : 'ArrowLeft']: index === 0 ? last : index - 1,
        Home: 0,
        End: last,
    }[key];
}
