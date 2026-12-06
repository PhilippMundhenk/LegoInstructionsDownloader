import {chromium} from 'playwright'; // run with NODE_PATH or from a project that has playwright; CHROME=path to chromium
import fs from 'fs';
const [,, root] = process.argv;
const svg = fs.readFileSync(root+'/docs/branding/icon.svg','utf8');
const b = await chromium.launch({executablePath:process.env.CHROME,args:['--no-sandbox']});
async function shot(html,w,h,out,transparent){
  const p = await b.newPage({viewport:{width:w,height:h}});
  await p.setContent(`<html><body style="margin:0;background:${transparent?'transparent':'#2A6FDB'}">${html}</body></html>`);
  await p.screenshot({path:out,omitBackground:!!transparent});
  await p.close();
}
const sized=(s)=>svg.replace('<svg ',`<svg width="${s}" height="${s}" style="display:block" `);
for (const [s,n] of [[192,'icon-192.png'],[512,'icon-512.png'],[180,'apple-touch-icon.png']])
  await shot(sized(s),s,s,root+'/public/icons/'+n,true);
// maskable: full-bleed blue, glyph inside the 80% safe zone
const inner=svg.replace(/<rect width="64" height="64" rx="14" fill="#2A6FDB"\/>/,'').replace('<svg ','<svg width="368" height="368" ');
await shot(`<div style="width:512px;height:512px;background:#2A6FDB;display:flex;align-items:center;justify-content:center">${inner}</div>`,512,512,root+'/public/icons/icon-maskable-512.png');
// social preview 1280x640
await shot(`<div style="width:1280px;height:640px;background:#2A6FDB;display:flex;align-items:center;justify-content:center;gap:40px;font-family:system-ui,sans-serif;color:#fff"><div style="width:300px">${sized(300)}</div><div><div style="font-size:120px;font-weight:700">Studstash</div><div style="font-size:36px;margin-top:8px;white-space:nowrap">Your brick sets and instructions, on your own disk</div></div></div>`,1280,640,root+'/docs/branding/social-preview.png');
await b.close();
