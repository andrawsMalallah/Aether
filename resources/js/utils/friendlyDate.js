const dayFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
const timeFormat = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });
const zoneFormat = new Intl.DateTimeFormat('en-GB', { dateStyle: 'full', timeStyle: 'long' });
const utcDayFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const utcTimeFormat = new Intl.DateTimeFormat('en-GB', { timeStyle: 'medium', timeZone: 'UTC' });

const nearbyDays = { '-1': 'yesterday', 0: 'today', 1: 'tomorrow' };

/** Whole calendar days from today, so "yesterday" follows the date and not a count of 24 hours. */
function daysFromToday(date) {
    const today = new Date();

    return Math.round((Date.UTC(date.getFullYear(), date.getMonth(), date.getDate())
        - Date.UTC(today.getFullYear(), today.getMonth(), today.getDate())) / 86400000);
}

/** "today at 09:07" or "28 December 2026 at 09:07", in the visitor's own time zone. */
export function friendlyDate(value) {
    const date = new Date(value);

    return `${nearbyDays[daysFromToday(date)] ?? dayFormat.format(date)} at ${timeFormat.format(date)}`;
}

/** The complete date with its time zone, for the tooltip. */
export function completeDate(value) {
    return zoneFormat.format(new Date(value));
}

/** For the audit log, where the second matters and the filters use UTC. */
export function exactUtcDate(value) {
    const date = new Date(value);

    return { day: utcDayFormat.format(date), time: utcTimeFormat.format(date) };
}
