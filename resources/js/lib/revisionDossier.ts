import {
    PDFArray,
    PDFDict,
    PDFDocument,
    PDFName,
    PDFNumber,
    StandardFonts,
    rgb,
} from 'pdf-lib';
import type { PDFPage } from 'pdf-lib';

type Link = { target: number; rect: number[] };

function jump(page: PDFPage, target: PDFPage, rect: number[]) {
    const context = page.doc.context;
    const link = context.obj({
        Type: 'Annot',
        Subtype: 'Link',
        Rect: rect,
        Border: [0, 0, 0],
        Dest: [target.ref, 'Fit'],
    });
    page.node.addAnnot(context.register(link));
}

// Rebind the internal links to the copied pages. Copying TCPDF's original
// annotation references also copies detached page trees into the new PDF.
async function append(doc: PDFDocument, source: PDFDocument) {
    const pages = source.getPages();
    const index = new Map(pages.map((p, i) => [p.ref.toString(), i]));
    const links = pages.map((page) => {
        const list: Link[] = [];
        const annotations = page.node.Annots();

        if (annotations) {
            for (let i = 0; i < annotations.size(); i++) {
                const entry = annotations.lookup(i, PDFDict);
                const dest = entry.lookupMaybe(PDFName.of('Dest'), PDFArray);
                const rect = entry.lookupMaybe(PDFName.of('Rect'), PDFArray);

                if (!dest || !rect || rect.size() !== 4) {
                    continue;
                }

                const target = index.get(dest.get(0).toString());

                if (target !== undefined) {
                    list.push({
                        target,
                        rect: [0, 1, 2, 3].map((k) =>
                            rect.lookup(k, PDFNumber).asNumber(),
                        ),
                    });
                }
            }

            page.node.delete(PDFName.of('Annots'));
        }

        return list;
    });
    const copies = await doc.copyPages(source, source.getPageIndices());
    copies.forEach((page, i) => {
        doc.addPage(page);
        const { scale, offset } = inset(page);

        for (const { target, rect } of links[i]) {
            jump(
                page,
                copies[target],
                rect.map((n, k) => n * scale + (k % 2 === 0 ? offset : 20)),
            );
        }
    });
}

function inset(page: PDFPage) {
    const scale = (page.getHeight() - 20) / page.getHeight();

    return { scale, offset: (page.getWidth() * (1 - scale)) / 2 };
}

export async function prepareDossier(originals: Blob[]) {
    if (originals.length !== 2) {
        throw new Error('Select two revisions.');
    }

    const sources = await Promise.all(
        originals.map(async (blob) =>
            PDFDocument.load(await blob.arrayBuffer()),
        ),
    );
    const pages = sources.map((source) => source.getPageCount());

    return {
        pages,
        async combine(front: Blob, from: number, to: number) {
            const doc = await PDFDocument.load(await front.arrayBuffer(), {
                updateMetadata: false,
            });
            const start = doc.getPageCount();

            if (start < 3) {
                throw new Error('Missing comparison pages.');
            }

            for (const source of sources) {
                await append(doc, source);
            }

            const all = doc.getPages();
            const font = await doc.embedFont(StandardFonts.HelveticaBold);
            const classification =
                doc.getSubject()?.split(' / ')[0].toUpperCase() ??
                'CONFIDENTIAL';
            const num = (n: number) => String(n).padStart(2, '0');
            const toc = all[1];
            // Row positions match RevisionDossierPdf::prepend (in points from the top).
            [2, start, start + pages[0]].forEach((target, i) => {
                const y = toc.getHeight() - 144 - 112 * i;
                jump(toc, all[target], [42, y - 100, 800, y]);
            });
            all.forEach((page, i) => {
                const width = page.getWidth();
                const { scale, offset } = inset(page);

                if (i >= 2) {
                    page.scaleContent(scale, scale);
                    page.translateContent(offset, 20);
                    // Start a new stream outside the source page transformation.
                    page.resetPosition();
                }

                const name =
                    i === 0
                        ? 'COVER'
                        : i === 1
                          ? 'CONTENTS'
                          : i < start
                            ? 'COMPARISON'
                            : 'REV. ' + num(i < start + pages[0] ? from : to);
                const color = i === 0 ? rgb(1, 1, 1) : rgb(0.12, 0.22, 0.34);
                const draw = (text: string, x: number) =>
                    page.drawText(text, { x, y: 6, size: 8, color, font });
                draw(
                    'DOSSIER   /   ' + name + '     /     ' + classification,
                    28,
                );

                if (i !== 1) {
                    draw(
                        i === 0 ? 'OPEN CONTENTS' : 'RETURN TO CONTENTS',
                        width / 2 - 50,
                    );
                    jump(page, toc, [0, 0, width, 20]);
                }

                draw(
                    'PAGE ' + num(i + 1) + ' / ' + num(all.length),
                    width - 93,
                );
            });
            const bytes = await doc.save({ useObjectStreams: false });

            return new Blob([new Uint8Array(bytes)], {
                type: 'application/pdf',
            });
        },
    };
}
