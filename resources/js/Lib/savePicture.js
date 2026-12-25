import html2canvas from 'html2canvas';

// The page is drawn at least this wide, so that a phone gives the whole week too.
const WIDTH = 1280;

/** Downloads a part of the page as a picture. A higher `scale` makes it sharper. */
export async function savePicture(element, fileName, scale) {
    const style = document.createElement('style');
    document.head.appendChild(style);
    style.sheet.insertRule('body > div:last-child img { display: inline-block; }');
    style.sheet.insertRule('td div > svg { display: none !important; }');

    try {
        const canvas = await html2canvas(element, {
            windowWidth: Math.max(window.innerWidth, WIDTH),
            // Phones can't make a very large picture.
            scale: window.innerWidth < WIDTH ? Math.min(scale, 3) : scale,
        });

        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = `${fileName}.png`;
        link.click();
    } finally {
        style.remove();
    }
}
