// The server sends the type and status of an app as fixed keys. These are the words people read for them.
// Compare the keys, never the words, so a word can change without breaking a page.
export const applicationTypes = {
    web: 'Web app',
    spa: 'Browser app',
    mobile: 'Mobile or desktop app',
    m2m: 'Machine client',
};

export const applicationStatuses = {
    testing: 'Testing',
    live: 'Live',
    suspended: 'Suspended',
    deleted: 'Deleted',
};
