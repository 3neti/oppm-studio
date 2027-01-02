import { PDFDocument, StandardFonts, rgb } from 'pdf-lib';
import type { RecoveryMark } from '@/composables/recoverySheet';

export async function addRecovery(
    source: Blob,
    marks: RecoveryMark[],
    mono: boolean,
) {
    const pdf = await PDFDocument.load(await source.arrayBuffer());
    const page = pdf.getPage(0);
    const font = await pdf.embedFont(StandardFonts.HelveticaBold);
    const scale = page.getWidth() / 841.8;
    const vertical = page.getHeight() / 595.2;

    for (const mark of marks) {
        const [r, g, b] = [1, 3, 5].map(
            (i) => parseInt(mark.fill.slice(i, i + 2), 16) / 255,
        );
        const gray = (r + g + b) / 3;
        const color = mono ? rgb(gray, gray, gray) : rgb(r, g, b);
        const x = mark.x * scale,
            y = page.getHeight() - mark.y * vertical;

        if (mark.text) {
            const size =
                Math.min(
                    mark.size!,
                    mark.w / font.widthOfTextAtSize(mark.text, 1),
                ) * scale;
            page.drawText(mark.text, { x, y, size, font, color });
        } else if (mark.w > 0) {
            page.drawRectangle({
                x,
                y: y - mark.h * vertical,
                width: mark.w * scale,
                height: mark.h * vertical,
                color,
            });
        }
    }

    return new Blob([new Uint8Array(await pdf.save())], {
        type: 'application/pdf',
    });
}
