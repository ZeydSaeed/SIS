/** Prints a sheet alone (not the page around it — the student result, the committee minutes), with the page's own styles, from a hidden frame. */
export function printSheet(sheet: HTMLElement | null, title: string, landscape = false): void {
    if (sheet === null) {
        return;
    }
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    if (doc === null || win === null) {
        frame.remove();

        return;
    }
    const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"], style'))
        .map((node) => node.outerHTML)
        .join('');
    doc.open();
    // Several periods make a wide table: the page turns to landscape. The table always fits the paper (app.css).
    const page = landscape ? '<style>@page { size: A4 landscape; margin: 10mm; }</style>' : '';
    doc.write(`<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8">${styles}${page}</head><body class="sis-student-result-print">${sheet.outerHTML}</body></html>`);
    doc.close();
    doc.title = title;
    let done = false;
    const go = () => {
        if (done) {
            return;
        }
        done = true;
        win.focus();
        win.print();
        window.setTimeout(() => frame.remove(), 1500);
    };
    frame.addEventListener('load', go);
    window.setTimeout(go, 900);
}
