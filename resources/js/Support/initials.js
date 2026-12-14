/**
 * Two letter monogram used by the avatars of the dashboard lists. It falls
 * back to the first two characters of a single word name so the avatar never
 * renders empty.
 */
export const getInitials = (name) => {
    if (!name) {
        return '?';
    }

    const words = String(name).trim().split(/\s+/);

    if (words.length > 1) {
        return `${words[0][0]}${words[1][0]}`.toUpperCase();
    }

    return name.substring(0, 2).toUpperCase();
};
