/** Tells whether a list is empty because of its filters or because there is nothing yet. */
export function hasFilters(filters) {
    return Object.values(filters).some((value) => value !== null && value !== '');
}
