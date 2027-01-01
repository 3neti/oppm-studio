import type { RevisionFacts } from './revisionComparison';
export type ArchivedPdf = {
    facts?: RevisionFacts[];
    series: string;
    revision: number;
    author: string;
    note: string;
    saved: number;
    filename: string;
    blob: Blob;
    classification: string;
};
type Action =
    | { action: 'read'; series: string }
    | { action: 'add'; entry: ArchivedPdf }
    | { action: 'delete'; series: string; revision: number }
    | { action: 'clear' };

export async function revisionArchive(change: Action): Promise<ArchivedPdf[]> {
    const db = await new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open('studio-pdf-archive', 1);
        request.onupgradeneeded = () =>
            request.result.createObjectStore('pdfs', {
                keyPath: ['series', 'revision'],
            });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

    try {
        return await new Promise<ArchivedPdf[]>((resolve, reject) => {
            const tx = db.transaction(
                'pdfs',
                change.action === 'read' ? 'readonly' : 'readwrite',
            );
            const store = tx.objectStore('pdfs');
            let rows: ArchivedPdf[] = [];
            tx.oncomplete = () => resolve(rows);
            tx.onabort = () => reject(tx.error);

            switch (change.action) {
                case 'read': {
                    const request = store.getAll(
                        IDBKeyRange.bound(
                            [change.series, 1],
                            [change.series, 99],
                        ),
                    );
                    request.onsuccess = () => {
                        rows = request.result;
                    };
                    break;
                }
                case 'add':
                    store.add(change.entry);
                    break;
                case 'delete':
                    store.delete([change.series, change.revision]);
                    break;
                case 'clear':
                    store.clear();
                    break;
            }
        });
    } finally {
        db.close();
    }
}

export function comparedRevisions(
    rows: ArchivedPdf[],
    left: number,
    right: number,
) {
    return [...new Set([left, right])].flatMap((number) =>
        rows.filter((row) => row.revision === number),
    );
}
