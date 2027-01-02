/**
 * @param {import('./planningBrief').ResearchMember['capacity']} profile
 * @param {number} month
 * @param {number} fallback
 */
export function monthLimit(profile, month, fallback) {
    if (!profile) {
        return fallback;
    }

    return month >= profile.from && month <= profile.to ? profile.limit : 0;
}

/** @param {number|undefined} hours @param {number} duration */
export function monthlyEffort(hours, duration) {
    return hours && duration ? hours / duration : undefined;
}

/** @param {number} hours @param {number|undefined} budget */
export function overHours(hours, budget) {
    return budget !== undefined && hours > budget + 1e-8;
}
