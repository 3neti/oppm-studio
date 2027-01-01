import assert from 'node:assert/strict';
import test from 'node:test';
import { PDFDocument, PDFName } from 'pdf-lib';
import { prepareDossier } from '../../resources/js/lib/revisionDossier.ts';

async function pdf(count, link = false) {
    const doc = await PDFDocument.create();
    for (let i = 0; i < count; i++) {
        doc.addPage([842, 595]);
    }
    if (link) {
        const annotation = doc.context.obj({
            Type: 'Annot',
            Subtype: 'Link',
            Rect: [0, 0, 120, 20],
            Dest: [doc.getPage(1).ref, 'Fit'],
        });
        doc.getPage(0).node.addAnnot(doc.context.register(annotation));
    }
    return new Blob([await doc.save()], { type: 'application/pdf' });
}
test('keeps revision links inside each copy and accounts for a multipage report', async () => {
    const a = await pdf(2, true);
    const b = await pdf(3, true);
    const prepared = await prepareDossier([a, b]);
    assert.deepEqual(prepared.pages, [2, 3]);
    const bytes = await prepared.combine(await pdf(4), 1, 3);
    const merged = await PDFDocument.load(await bytes.arrayBuffer());
    assert.equal(merged.getPageCount(), 9);
    const destinations = (index) =>
        merged
            .getPage(index)
            .node.Annots()
            .asArray()
            .map((ref) => {
                const destination = merged.context
                    .lookup(ref)
                    .lookup(PDFName.of('Dest'))
                    .get(0);
                return merged
                    .getPages()
                    .findIndex((page) => page.ref === destination);
            });
    assert.deepEqual(destinations(1), [2, 4, 6]);
    assert.deepEqual(destinations(4), [5, 1]);
    assert.deepEqual(destinations(6), [7, 1]);
    assert.deepEqual(destinations(8), [1]);
    assert.equal(
        (await PDFDocument.load(await a.arrayBuffer()))
            .getPage(0)
            .node.Annots()
            .size(),
        1,
    );
});
test('rejects an incomplete pair or missing report', async () => {
    const source = await pdf(1);
    await assert.rejects(prepareDossier([source]), /two revisions/);
    const prepared = await prepareDossier([source, source]);
    await assert.rejects(prepared.combine(source, 1, 2), /Missing comparison/);
});
