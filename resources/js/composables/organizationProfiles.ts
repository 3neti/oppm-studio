import { computed, ref } from 'vue';
import { brandedBook, brandedPdf } from '@/routes/studio';

export type OrganizationProfile = {
    organization: string;
    reference: string;
    classification: string;
    color: string;
    logo: string;
};
type Selection = { organization: string; id: string; number: number };
type Library = {
    revisions?: Selection[];
    profiles: OrganizationProfile[];
    active: string;
};
const key = 'studio.organizationProfiles.v1';
export const profileError = ref('');
export const exporting = ref(false);

export function checkProfile(raw: OrganizationProfile): OrganizationProfile {
    const { organization, reference, classification, color, logo } = raw;

    if (
        ![organization, reference, classification, color, logo].every(
            (value) => typeof value === 'string',
        ) ||
        !organization.trim() ||
        organization.length > 48 ||
        /[\p{Cc}]/u.test(organization) ||
        !/^[-A-Za-z0-9._ ]{0,32}$/.test(reference) ||
        !['Confidential', 'Internal', 'Restricted', 'Public'].includes(
            classification,
        ) ||
        !/^#[a-f0-9]{6}$/i.test(color) ||
        logo.length > 700000 ||
        (logo && !/^data:image\/(png|jpeg);base64,[a-z0-9+/]+=*$/i.test(logo))
    ) {
        throw new Error('Invalid organization profile.');
    }

    return {
        organization: organization.trim(),
        reference: reference.trim(),
        classification,
        color,
        logo,
    };
}
function load(): Library {
    try {
        const stored = localStorage.getItem(key);

        if (stored) {
            const data = JSON.parse(stored);

            return {
                profiles: data.profiles.map(checkProfile),
                revisions: Array.isArray(data.revisions)
                    ? data.revisions.filter(
                          (item: Selection) =>
                              item &&
                              Number.isInteger(item.number) &&
                              item.number >= 1 &&
                              item.number <= 99,
                      )
                    : [],
                active: data.active,
            };
        }
    } catch {
        profileError.value =
            'Saved branding unavailable. Check browser storage.';
    }

    return { profiles: [], active: '' };
}
const library = ref<Library>(
    typeof window === 'undefined' ? { profiles: [], active: '' } : load(),
);

if (typeof window !== 'undefined') {
    window.addEventListener('storage', (event) => {
        if (event.key === key || event.key === null) {
            library.value = load();
        }
    });
}

export const profiles = computed(() => library.value.profiles);
export const activeProfile = computed(() =>
    profiles.value.find((p) => p.organization === library.value.active),
);
export function clearProfiles() {
    localStorage.removeItem(key);
    library.value = { profiles: [], active: '' };
}
export function selectedRevision(id: string) {
    return (
        library.value.revisions?.find(
            (item) =>
                item.id === id && item.organization === library.value.active,
        )?.number ?? 1
    );
}
export function chooseRevision(id: string, number: number) {
    const organization = library.value.active;
    const remaining = (library.value.revisions ?? []).filter(
        (item) => item.id !== id || item.organization !== organization,
    );

    if (number > 1) {
        remaining.push({ organization, id, number });
    }

    selectProfile(organization, profiles.value, remaining);
}
export function selectProfile(
    active: string,
    items = profiles.value,
    revisions = library.value.revisions ?? [],
) {
    try {
        const data = {
            active,
            profiles: items,
            revisions: revisions.filter((row) =>
                items.some(
                    (profile) => profile.organization === row.organization,
                ),
            ),
        };
        localStorage.setItem(key, JSON.stringify(data));
        library.value = data;
        profileError.value = '';

        return true;
    } catch {
        profileError.value =
            'Could not save branding. Check available browser storage.';

        return false;
    }
}
export async function saveProfile(input: OrganizationProfile) {
    const profile = checkProfile(input);

    if (profile.logo) {
        const image = new Image();
        image.src = profile.logo;
        await image.decode();

        if (image.naturalWidth > 2000 || image.naturalHeight > 2000) {
            throw new Error('Logo exceeds 2,000 pixels.');
        }
    }

    return selectProfile(profile.organization, [
        ...profiles.value.filter(
            (item) => item.organization !== profile.organization,
        ),
        profile,
    ]);
}
export function downloadBlob(blob: Blob, filename: string) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 60000);
}
export async function exportProfile(
    url: string,
    profile: OrganizationProfile,
    preview = false,
    documentRevision = 1,
    capture = false,
    comparison?: Record<string, unknown>,
    originals?: Blob[],
    sections?: { title: string; lines: string[] }[],
    finish?: (source: Blob) => Promise<Blob>,
) {
    if (exporting.value) {
        return;
    }

    const tab = preview ? window.open('about:blank', '_blank') : null;

    if (preview && !tab) {
        profileError.value = 'Allow the preview window and retry.';

        return;
    }

    if (tab) {
        tab.opener = null;
    }

    exporting.value = true;
    profileError.value = '';

    try {
        const body = new FormData();
        const params = new URL(url, location.href).searchParams;

        const dossier = originals
            ? await (
                  await import('@/lib/revisionDossier')
              ).prepareDossier(originals)
            : null;

        if (comparison) {
            body.set('revision', params.get('revision') ?? '');
            body.set(
                'comparison',
                JSON.stringify(
                    dossier
                        ? { ...comparison, pages: dossier.pages }
                        : comparison,
                ),
            );
        } else {
            params.forEach((value, name) => body.set(name, value));
        }

        sections?.forEach((section, i) => {
            body.set('sections[' + i + '][title]', section.title);
            section.lines.forEach((line) =>
                body.append('sections[' + i + '][lines][]', line),
            );
        });

        if (capture) {
            body.set('archive_facts', '1');
        }

        body.set('document_revision', String(documentRevision));
        const { logo, ...fields } = profile;

        for (const [name, value] of Object.entries(fields)) {
            body.set(name, value);
        }

        if (logo) {
            const [header, bytes] = logo.split(',');
            const type = header.includes('png') ? 'png' : 'jpeg';
            body.set(
                'logo',
                new Blob(
                    [Uint8Array.from(atob(bytes), (ch) => ch.charCodeAt(0))],
                    { type: 'image/' + type },
                ),
                'logo.' + type,
            );
        }

        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch(
            !comparison && params.has('book_from')
                ? brandedBook.url()
                : brandedPdf.url(),
            {
                method: 'POST',
                body,
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                },
            },
        );

        if (
            !response.ok ||
            !response.headers
                .get('Content-Type')
                ?.includes(capture ? 'application/json' : 'application/pdf')
        ) {
            profileError.value =
                response.status === 422
                    ? (await response.json()).message
                    : response.status === 409
                      ? 'Plan changed. Reload before exporting.'
                      : 'Could not create the branded PDF.';
            tab?.close();

            return;
        }

        if (capture) {
            const { pdf, filename, facts } = await response.json();
            const bytes = Uint8Array.from(atob(pdf), (c) => c.charCodeAt(0));

            return {
                blob: new Blob([bytes], { type: 'application/pdf' }),
                filename,
                facts,
            };
        }

        const original = await response.blob();
        const blob = finish ? await finish(original) : original;

        if (tab) {
            const source = URL.createObjectURL(blob);
            tab.location.replace(source);
            setTimeout(() => URL.revokeObjectURL(source), 60000);
        } else {
            const filename =
                response.headers
                    .get('Content-Disposition')
                    ?.match(/filename="([^"]+)"/)?.[1] ?? 'report.pdf';

            if (dossier && comparison) {
                const assembled = await dossier.combine(
                    blob,
                    Number(comparison.from),
                    Number(comparison.to),
                );
                downloadBlob(
                    assembled,
                    filename.replace('-comparison-rev-', '-dossier-rev-'),
                );
            } else {
                downloadBlob(blob, filename);
            }
        }
    } catch {
        tab?.close();
        profileError.value = originals
            ? 'Could not assemble the dossier. Check the saved PDFs and try again.'
            : 'Unable to export with this organization profile.';
    } finally {
        exporting.value = false;
    }
}
