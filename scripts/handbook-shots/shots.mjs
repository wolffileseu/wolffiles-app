// Nimmt alle Bilder des Handbuchs in Deutsch, Französisch und Englisch auf: public/images/handbook/{de,fr,en}/<name>.webp
// Aufruf über run.sh. Einzelne Bilder: run.sh reject-dialog list-pending   Nur eine Sprache: HANDBOOK_LANG=de run.sh
import { mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { launch, sleep } from './cdp.mjs';
import { shots } from './list.mjs';

const base = process.env.HANDBOOK_URL, root = `${import.meta.dirname}/../..`;
const marks = readFileSync(`${import.meta.dirname}/marks.js`, 'utf8');
const only = process.argv.slice(2), langs = (process.env.HANDBOOK_LANG || 'de,fr,en').split(',');
const limit = 250 * 1024;
let failed = 0;

for (const lang of langs) {
    const out = `${root}/public/images/handbook/${lang}`;
    mkdirSync(out, { recursive: true });
    const page = await launch({ width: 1280, height: 900, args: [`--lang=${lang}`] });
    await page.send('Network.setExtraHTTPHeaders', { headers: { 'Accept-Language': lang } });
    await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    await page.send('Page.addScriptToEvaluateOnNewDocument', { source: "try { localStorage.setItem('cookie_consent', 'essential') } catch {}" });
    let who = null;
    const settle = async () => {
        await page.until('document.readyState === "complete" && document.fonts.status === "loaded"');
        await page.until('!document.querySelector(".fi-loading-indicator:not([style*=none])") || true');
        await sleep(450);
        await page.eval('document.querySelectorAll("img[loading=lazy]").forEach(i => i.loading = "eager"); await Promise.race([Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r }))), new Promise(r => setTimeout(r, 8000))])');
    };
    const login = async as => {
        if (who === as) return;
        await page.send('Network.clearBrowserCookies');
        who = as;
        if (as === 'guest') return;
        await page.goto(`${base}/login`);
        await page.eval(`document.querySelector('input[name=email]').value='${as}-${lang}@example.org';document.querySelector('input[name=password]').value='handbook-demo';`);
        await page.eval(`setTimeout(() => document.querySelector('input[name=password]').form.submit(), 10)`);
        await page.until('!location.pathname.endsWith("/login")', 'Anmeldung ' + as, 30000);
        await settle();
    };
    for (const [name, shot] of Object.entries(shots)) {
        if (only.length && !only.includes(name)) continue;
        try {
            await login(shot.as || 'moderator');
            await page.size(shot.width || 1280, shot.height || 1500, shot.scale || 1.5, !!shot.mobile);
            await page.goto(base + (typeof shot.url === 'function' ? shot.url(lang) : shot.url));
            await settle();
            await page.eval(marks);
            if (shot.margin) await page.eval(`document.querySelector('.fi-main').style.paddingRight = '90px'`);
            for (const step of shot.steps || []) {
                const s = typeof step === 'function' ? step(lang) : step;
                if (s.click) await page.eval(`hb.click(${JSON.stringify(s.click)})`);
                if (s.run) await page.eval(s.run);
                if (s.wait) await page.until(s.wait.startsWith('js:') ? s.wait.slice(3) : `document.querySelector(${JSON.stringify(s.wait)})?.getBoundingClientRect().height > 1`, s.wait);
                await sleep(s.ms ?? 500);
            }
            await settle();
            await page.eval('document.activeElement?.blur?.(); document.querySelectorAll(".fi-no-notification").forEach(n => n.remove())');
            const broken = await page.eval('return hb.broken()');
            if (broken.length) throw new Error('kaputte Bilder: ' + broken.join(', '));
            const clip = await page.eval(`return hb.draw(${JSON.stringify({ marks: shot.marks, clip: shot.clip, pad: shot.pad, min: shot.min })})`);
            await sleep(80);
            let data, quality = 88;
            do {
                data = Buffer.from((await page.send('Page.captureScreenshot', { format: 'webp', quality, clip })).data, 'base64');
                quality -= 8;
            } while (data.length > limit && quality > 30);
            writeFileSync(`${out}/${name}.webp`, data);
            console.log(lang, name, `${Math.round(clip.width)}x${Math.round(clip.height)}`, Math.round(data.length / 1024) + ' KB');
        } catch (e) {
            failed++;
            console.log(lang, name, 'FEHLER', e.message.split('\n')[0]);
            if (process.env.HANDBOOK_DEBUG) writeFileSync(`${process.env.HANDBOOK_RUN}/fail-${lang}-${name}.png`, Buffer.from((await page.send('Page.captureScreenshot', { format: 'png' })).data, 'base64'));
        }
    }
    await page.close();
}
process.exit(failed ? 1 : 0);
