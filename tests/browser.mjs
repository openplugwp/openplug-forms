// What only a browser can say about assets/form.js. Called by test.mjs, on the same throwaway WordPress.
// It needs Chrome: its path is in CHROME, or the usual one of macOS. Without it, these checks are skipped.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { check, php, url } from './lib.mjs';

export const CHROME = process.env.CHROME ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** Opens a hidden browser: `run` evaluates code in the page, `go` opens an address, `send` speaks to it directly. */
export async function open() {
  const folder = mkdtempSync(join(tmpdir(), 'openplug-'));
  const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${folder}`, '--no-first-run', '--window-size=1000,1400', 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
  const port = await new Promise((done, stop) => {
    let said = '';
    chrome.stderr.on('data', (data) => { said += data; const m = said.match(/DevTools listening on ws:\/\/[^:]+:(\d+)/); if (m) done(m[1]); });
    setTimeout(() => stop(new Error('Chrome does not start')), 20000).unref();
  });
  const target = (await (await fetch(`http://127.0.0.1:${port}/json`, {})).json()).find((t) => t.type === 'page');
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((r) => { ws.onopen = r; });
  let n = 0;
  const wait = {};
  const errors = [];
  ws.onmessage = ({ data }) => {
    const m = JSON.parse(data);
    if (m.id) wait[m.id]?.(m.result ?? m);
    else if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text);
  };
  const send = (method, params = {}) => new Promise((r) => { wait[++n] = r; ws.send(JSON.stringify({ id: n, method, params })); });
  const run = async (expression) => { const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true }); return r.exceptionDetails ? `ERROR ${r.exceptionDetails.exception?.description}` : r.result?.value; };
  const until = async (expression) => { for (let i = 0; i < 40; i++) { if (await run(expression) === true) return true; await sleep(150); } return false; };
  const go = async (path) => { await send('Page.navigate', { url: url + path }); await sleep(200); return until(`document.readyState==='complete'&&!!document.querySelector('form.openplug-form')`); };
  const type = async (selector, text) => { await run(`document.querySelector(${JSON.stringify(selector)}).focus()`); await send('Input.insertText', { text }); };
  const press = (key, code) => send('Input.dispatchKeyEvent', { type: 'keyDown', key, windowsVirtualKeyCode: code, text: key === 'Enter' ? '\r' : ' ' }).then(() => send('Input.dispatchKeyEvent', { type: 'keyUp', key, windowsVirtualKeyCode: code }));
  await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
  const close = async () => { ws.close(); chrome.kill(); await sleep(500); rmSync(folder, { recursive: true, force: true, maxRetries: 5 }); };
  return { send, run, until, go, type, press, errors, close };
}

export async function browser({ mails, reset }) {
  if (!existsSync(CHROME)) return console.log('  Chrome is not here: the checks in the browser are skipped');
  const field = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
  const blocks = [
    { type: 'text', label: 'Name', name: 'name', required: true }, { type: 'text', label: 'Code', name: 'code' }, { type: 'radio', label: 'Answer', name: 'answer', options: 'Email\nPhone' },
    { type: 'text', label: 'Phone', name: 'phone', required: true, showIf: 'answer', showIs: 'Phone' }, { type: 'file', label: 'File', name: 'file' },
  ].map(field).join('');
  const [id, link] = php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'Live','post_content'=>base64_decode('${Buffer.from(blocks).toString('base64')}')]));update_post_meta($i,'openplug_form_settings',['to'=>'a@example.test','success'=>'Arrived']);$b='<!-- wp:openplug/form {"id":'.$i.'} /-->';$p=wp_insert_post(['post_type'=>'page','post_title'=>'Live','post_status'=>'publish','post_content'=>$b.$b]);file_put_contents(WPMU_PLUGIN_DIR.'/v.php','<?php add_filter("openplug_forms_value",function($v,$f){return "code"===$f["name"]&&"bad"===$v?new WP_Error("x","Wrong code"):$v;},10,2);');return [$i,str_replace(home_url(),'',get_permalink($p))];`);
  const names = () => php(`return array_map(function($p){return $p->post_title;},get_posts(['post_type'=>'openplug_entry','post_parent'=>${id},'numberposts'=>-1]));`);
  const b = await open();
  const status = `document.querySelector('.openplug-form__status').textContent`;
  try {
    reset();
    await b.go(link);
    check('browser: the label of the second copy leads to its field', await b.run(`(()=>{const f=document.querySelectorAll('form.openplug-form')[1];f.querySelector('[data-field=name] label').click();return document.activeElement===f.elements['fields[name]'];})()`) === true);
    check('browser: nothing to scroll sideways, also from right to left', await b.run(`(()=>{const d=document.documentElement;const a=d.scrollWidth<=d.clientWidth;d.dir='rtl';const c=d.scrollWidth<=d.clientWidth;d.dir='ltr';return a&&c;})()`) === true);
    // With the keyboard only: a mistake found by the server, then the right answer.
    await b.type('[name="fields[name]"]', 'Keyboard');
    await b.type('[name="fields[code]"]', 'bad');
    await sleep(2100);
    await b.press('Enter', 13);
    check('browser: a mistake is said, marked and in focus', await b.until(`document.activeElement.name==='fields[code]'&&document.activeElement.getAttribute('aria-invalid')==='true'&&document.getElementById(document.activeElement.getAttribute('aria-describedby')).textContent==='Wrong code'`) && await b.run(`document.querySelector('[name="fields[name]"]').value`) === 'Keyboard');
    await b.run(`document.querySelector('[name="fields[code]"]').select()`);
    await b.type('[name="fields[code]"]', 'good');
    await b.press('Enter', 13);
    check('browser: then the thanks are in focus', await b.until(`document.activeElement.className==='openplug-form__status'&&${status}==='Arrived'`) && names().join() === 'Keyboard', await b.run(status));

    // Without connection.
    await b.type('[name="fields[name]"]', 'Train');
    await b.send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 });
    await b.run(`document.querySelector('form.openplug-form').requestSubmit()`);
    check('browser: without connection what was typed stays', await b.until(`${status}.includes('did not leave')`) && await b.run(`document.querySelector('[name="fields[name]"]').value`) === 'Train', await b.run(status));
    await b.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
    await b.run(`document.querySelector('form.openplug-form').requestSubmit()`);
    check('browser: and leaves when it is back', await b.until(`${status}==='Arrived'`) && names().includes('Train'));

    // A file over the limit does not travel.
    const large = await b.run(`(async()=>{let n=0;const real=window.fetch;window.fetch=(...a)=>{n++;return real(...a)};const f=document.querySelector('form.openplug-form');f.elements['fields[name]'].value='Large';const i=f.elements['fields[file]'];i.dataset.size='10';const d=new DataTransfer();d.items.add(new File(['x'.repeat(50)],'a.txt'));i.files=d.files;f.requestSubmit();await new Promise(r=>setTimeout(r,100));window.fetch=real;return [n,i.getAttribute('aria-invalid'),${status}].join('|');})()`);
    check('browser: a file too large is stopped at once', large.startsWith('0|true|The file is too large'), large);

    // A form that comes later, as in a popup, with a field that depends on another.
    await b.go(link);
    const later = await b.run(`(async()=>{const f=document.querySelector('form.openplug-form');const html=f.outerHTML.replace(' data-ready=""','');document.querySelectorAll('form.openplug-form').forEach(x=>x.remove());await new Promise(r=>setTimeout(r,50));const p=document.createElement('div');p.innerHTML=html;document.body.append(p);await new Promise(r=>setTimeout(r,50));const n=p.querySelector('form');const see=()=>getComputedStyle(n.querySelector('[data-field=phone]')).display!=='none';const a=see();n.querySelector('[value=Phone]').click();const c=see()&&n.elements['fields[phone]'].required;n.querySelector('[value=Email]').click();const e=see();n.elements['fields[name]'].value='Popup';window.stay=1;await new Promise(r=>setTimeout(r,2100));n.requestSubmit();return [a,c,e].join();})()`);
    check('browser: a form that comes later works too', later === 'false,true,false' && await b.until(`${status}==='Arrived'`) && await b.run('window.stay') === 1 && names().includes('Popup'), later);

    // The answer gets lost on the way: the browser sends the form again, by itself.
    await b.go(link);
    await b.type('[name="fields[name]"]', 'Once');
    await sleep(2100);
    await b.run(`(()=>{const real=window.fetch;window.fetch=async(...a)=>{await real(...a);return new Response('<b>Warning</b> {');};document.querySelector('form.openplug-form').requestSubmit();})()`);
    check('browser: a message sent again is received once', await b.until(`location.search.includes('opform_sent=1')&&document.readyState==='complete'&&${status}==='Arrived'`) && names().filter((x) => x === 'Once').length === 1, `${await b.run('location.href')} ${names()}`);
    check('browser: no errors in the console', b.errors.length === 0, b.errors.join('\n'));
  } finally {
    await b.close();
    php(`unlink(WPMU_PLUGIN_DIR.'/v.php');return 1;`);
  }
  mails();
  reset();
}
