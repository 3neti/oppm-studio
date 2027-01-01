function code(text: string, limit: number) {
    const value = text
        .normalize('NFKD')
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '');

    if (value) {
        return value.slice(0, limit);
    }

    let hash = 0;

    for (const character of text) {
        hash = (Math.imul(hash, 31) + character.codePointAt(0)!) >>> 0;
    }

    return hash.toString(36).toUpperCase().slice(0, limit);
}

export function documentReference(
    organization: string,
    project: string,
    params: URLSearchParams,
    reviewDate?: string,
) {
    const task = project.match(/\btask\s*#?(\d{1,3})\b/i);
    const suffix = task ? '-T' + task[1] : '';
    const prefix =
        code(organization, 5) + '-' + code(project, 7 - suffix.length) + suffix;
    const compact = (date: string) => date.replaceAll('-', '');
    const from = params.get('book_from');
    const to = params.get('book_to');

    if (from && to) {
        return [
            prefix,
            'BOOK',
            compact(from).slice(2),
            compact(to).slice(2),
        ].join('-');
    }

    const weekly = params.get('weekly');

    if (weekly) {
        return [
            prefix,
            params.get('weekly_packet') === '1' ? 'WRP' : 'WKS',
            compact(weekly),
        ].join('-');
    }

    const meeting = params.get('meeting');

    if (meeting) {
        const kind = params.get('packet') === '1' ? 'PKT' : 'SUM';

        return [
            prefix,
            params.get('historical') === '1' ? kind : 'LIVE-' + kind,
            compact(meeting),
        ].join('-');
    }

    return [
        prefix,
        'OPPM',
        compact(reviewDate || new Date().toISOString().slice(0, 10)),
    ].join('-');
}
