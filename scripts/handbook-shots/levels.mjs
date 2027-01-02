// Rechnet die erfundenen Levelbilder nach $HANDBOOK_RUN/levels (nur wenn sie fehlen).
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { launch } from './cdp.mjs';
const out = process.env.HANDBOOK_RUN + '/levels';
mkdirSync(out, { recursive: true });
const names = ['winter', 'desert', 'harbour', 'village', 'station', 'beach'];
if (!names.every(n => existsSync(`${out}/${n}.jpg`))) {
    const page = await launch({ width: 1280, height: 720, args: (process.env.CHROME_GPU || '--use-angle=swiftshader --enable-unsafe-swiftshader').split(' ') });
    for (const [i, name] of names.entries()) {
        await page.goto(`file://${import.meta.dirname}/level.html?s=${i}`);
        await page.until('document.title', 'Bild fertig', 120000);
        const title = await page.eval('return document.title');
        if (title !== 'ok') throw new Error(title);
        const { data } = await page.send('Page.captureScreenshot', { format: 'jpeg', quality: 90 });
        writeFileSync(`${out}/${name}.jpg`, Buffer.from(data, 'base64'));
        console.log(name);
    }
    await page.close();
}
