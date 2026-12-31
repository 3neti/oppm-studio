export type Stats = { tasks: number; complete: number; squares: number };
export type Copy = {
    automatic?: boolean;
    project?: string;
    snapshot: string;
    revision: string;
    stats: Stats;
    time: number;
};
const key = 'guest-v1';
type Change =
    | { action: 'read' }
    | { action: 'clear' }
    | { action: 'toggle'; paused: boolean }
    | { action: 'delete'; expectedTime?: number }
    | { action: 'save'; copy: Copy; expectedTime?: number }
    | { action: 'auto'; copy: Copy; from: string };
type State = { copy?: Copy; paused: boolean };

export async function guestDraft() {
    return (await draftState({ action: 'read' })).copy;
}

export async function draftState(change: Change): Promise<State> {
    const db = await new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open('oppm-studio', 1);
        request.onupgradeneeded = () =>
            request.result.createObjectStore('drafts');
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });

    try {
        return await new Promise<State>((resolve, reject) => {
            const tx = db.transaction(
                'drafts',
                change.action === 'read' ? 'readonly' : 'readwrite',
            );
            tx.onabort = () => reject(tx.error);
            const store = tx.objectStore('drafts');
            const read = store.get(key);
            const setting = store.get(key + '-paused');
            setting.onsuccess = () => {
                const state: State = {
                    copy: read.result,
                    paused: setting.result === true,
                };
                const old = state.copy;
                tx.oncomplete = () => resolve(state);

                if (change.action === 'clear') {
                    store.delete(key);
                    store.put(true, key + '-paused');
                    state.copy = undefined;
                    state.paused = true;

                    return;
                }

                if (change.action === 'read') {
                    return;
                }

                if (change.action === 'toggle' || change.action === 'delete') {
                    if (
                        change.action === 'delete' &&
                        old?.time !== change.expectedTime
                    ) {
                        reject(
                            new Error(
                                'Another tab changed this draft. Reopen Local draft to review it.',
                            ),
                        );

                        return;
                    }

                    state.paused = change.action === 'delete' || change.paused;
                    store.put(state.paused, key + '-paused');

                    if (change.action === 'delete') {
                        store.delete(key);
                        state.copy = undefined;
                    }

                    return;
                }

                if (change.action === 'auto') {
                    if (state.paused || (old && old.revision !== change.from)) {
                        return;
                    }
                } else if (old?.time !== change.expectedTime) {
                    reject(
                        new Error(
                            'Another tab changed this draft. Reopen Local draft to review it.',
                        ),
                    );

                    return;
                }

                state.copy = {
                    ...change.copy,
                    time: Math.max(Date.now(), (old?.time ?? 0) + 1),
                };
                store.put(state.copy, key);
            };
        });
    } finally {
        db.close();
    }
}
