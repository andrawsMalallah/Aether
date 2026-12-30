// The first letter of each of the first two words of a name, shown where there is no photo.
// Array.from keeps characters outside the basic range, such as emoji, in one piece.
export const initials = (name) => name.trim().split(/\s+/).slice(0, 2).map((word) => Array.from(word)[0]).join('').toUpperCase();
