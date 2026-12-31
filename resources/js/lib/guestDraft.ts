export type Stats = { tasks: number; complete: number; squares: number };
export type Copy = {
    project?: string;
    snapshot: string;
    revision: string;
    stats: Stats;
    time: number;
};
const key = 'guest-v1';
export async function guestDraft(
    action: 'read' | 'save' | 'delete' = 'read',
    expectedTime?: number,
    copy?: Copy,
): Promise<Copy | undefined> {
    const db = await new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open('oppm-studio', 1);
        request.onupgradeneeded = () =>
            request.result.createObjectStore('drafts');
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });

    try {
        return await new Promise<Copy | undefined>((resolve, reject) => {
            const tx = db.transaction(
                'drafts',
                action === 'read' ? 'readonly' : 'readwrite',
            );
            tx.onabort = () => reject(tx.error);
            const store = tx.objectStore('drafts');
            const read = store.get(key);
            read.onsuccess = () => {
                const existing: Copy | undefined = read.result;

                if (action !== 'read' && existing?.time !== expectedTime) {
                    reject(
                        new Error(
                            'Another tab changed this draft. Reopen Local draft to review it.',
                        ),
                    );

                    return;
                }

                if (action === 'save' && copy) {
                    store.put(copy, key);
                    tx.oncomplete = () => resolve(copy);
                } else if (action === 'delete') {
                    store.delete(key);
                    tx.oncomplete = () => resolve(undefined);
                } else {
                    tx.oncomplete = () => resolve(existing);
                }
            };
        });
    } finally {
        db.close();
    }
}
