// Changing a form directly on the form, in the editor of WordPress. Called by test.mjs, on the same throwaway WordPress.
import { existsSync } from 'node:fs';
import { check, php, url } from './lib.mjs';
import { CHROME, open } from './browser.mjs';

export async function editor({ admin, mails, reset }) {
  if (!existsSync(CHROME)) return;
  reset(); mails();
  const id = php(`$b='<!-- wp:openplug/form-field {"type":"select","label":"Subject","name":"subject","options":"Information\\nRepairs","value":"Repairs"} /-->'."\\n\\n".'<!-- wp:openplug/form-field {"label":"Model","name":"model","showIf":"subject","showIs":"Repairs"} /-->'."\\n\\n".'<!-- wp:openplug/form-submit {"text":"Send"} /-->';$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'On the form','post_content'=>$b]));update_post_meta($i,'openplug_form_settings',['to'=>'office@example.test','rules'=>[['field'=>'subject','is'=>'Repairs','to'=>'workshop@example.test','success'=>'']]]);return $i;`);
  const b = await open();
  // Pieces of the page, and of the canvas inside it.
  const canvas = `(document.querySelector('iframe[name="editor-canvas"]')?.contentDocument??document)`;
  const inside = (code) => b.run(`(()=>{const d=${canvas};${code}})()`);
  const soon = (code) => b.until(`(()=>{const d=${canvas};return !!(${code});})()`);
  const field = (label) => `[...d.querySelectorAll('[data-type="openplug/form-field"]')].find((f)=>f.textContent.includes('${label}'))`;
  const data = (code) => b.run(`(()=>{const s=wp.data.select('core/block-editor');const f=s.getBlocks();return ${code};})()`);
  const key = async (name, code) => { for (const type of ['keyDown', 'keyUp']) await b.send('Input.dispatchKeyEvent', { type, key: name, code: name, windowsVirtualKeyCode: code, ...(type === 'keyDown' && name === 'Enter' ? { text: '\r' } : {}) }); };
  const write = (text) => b.send('Input.insertText', { text });
  const button = (words) => b.run(`(()=>{const x=[...document.querySelectorAll('button')].find((e)=>e.textContent.trim()===${JSON.stringify(words)});x?.scrollIntoView();x?.click();return !!x;})()`);
  const panel = async (title) => { await b.run(`(()=>{const x=[...document.querySelectorAll('.components-panel__body-toggle')].find((e)=>e.textContent.trim()==='${title}');if(x&&x.getAttribute('aria-expanded')!=='true')x.click();return !!x;})()`); };
  try {
    await b.send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1200, deviceScaleFactor: 1, mobile: false });
    for (const [name, value] of Object.entries(admin.cookies)) await b.send('Network.setCookie', { name, value, url });
    await b.send('Page.navigate', { url: `${url}/wp-admin/post.php?post=${id}&action=edit` });
    check('editor: the form opens', await soon(`d.querySelector('[data-type="openplug/form-submit"]')`));
    await b.run(`wp.data.dispatch('core/preferences').set('core/edit-post','welcomeGuide',false);wp.data.dispatch('core/preferences').set('core','enableChoosePatternModal',false)`);

    // Choices.
    await data(`wp.data.dispatch('core/block-editor').selectBlock(f[0].clientId)`);
    check('editor: the choices are on the form', await soon(`d.querySelectorAll('.opforms-choices input').length===2`));
    await inside(`d.querySelectorAll('.opforms-choices input')[1].focus();d.querySelectorAll('.opforms-choices input')[1].select()`);
    await write('Workshop');
    await key('Enter', 13);
    await soon(`d.activeElement===d.querySelectorAll('.opforms-choices input')[2]`);
    await write('Invoices');
    await b.until(`wp.data.select('core/block-editor').getBlocks()[0].attributes.options==='Information\\nWorkshop\\nInvoices'`);
    check('editor: click, write, Enter for one more', await data(`f[0].attributes.options`) === 'Information\nWorkshop\nInvoices', JSON.stringify(await data(`f[0].attributes`)));
    check('editor: what waited for a choice follows its new name', await data(`f[0].attributes.value+'|'+f[1].attributes.showIs+'|'+wp.data.select('core/editor').getEditedPostAttribute('meta').openplug_form_settings.rules[0].is`) === 'Workshop|Workshop|Workshop');
    await key('Enter', 13);
    await soon(`d.querySelectorAll('.opforms-choices input').length===4`);
    await inside(`const t=new DataTransfer();t.setData('text/plain','1. Red\\r\\n2. Green\\r\\n3. Blue 10x15');d.activeElement.dispatchEvent(new ClipboardEvent('paste',{clipboardData:t,bubbles:true,cancelable:true}))`);
    await soon(`d.querySelectorAll('.opforms-choices input').length===6`);
    check('editor: a pasted list becomes choices', await data(`f[0].attributes.options`) === 'Information\nWorkshop\nInvoices\nRed\nGreen\nBlue 10x15', await data(`f[0].attributes.options`));
    await inside(`d.querySelectorAll('.opforms-move')[5].focus()`);
    await key('ArrowUp', 38);
    await b.until(`wp.data.select('core/block-editor').getBlocks()[0].attributes.options.endsWith('Blue 10x15\\nGreen')`);
    check('editor: moved with the keyboard, and the focus goes along', (await data(`f[0].attributes.options`)).endsWith('Red\nBlue 10x15\nGreen') && await soon(`d.activeElement===d.querySelectorAll('.opforms-move')[4]`), await data(`f[0].attributes.options`));
    const spot = (i) => b.run(`(()=>{const d=${canvas};const e=d.querySelectorAll('.opforms-move')[${i}];const r=e.getBoundingClientRect();const o=document.querySelector('iframe[name="editor-canvas"]')?.getBoundingClientRect()??{left:0,top:0};return [o.left+r.left+r.width/2,o.top+r.top+r.height/2,r.height];})()`);
    const [x, from] = await spot(5);
    const [, to, tall] = await spot(0);
    await b.send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y: from, button: 'left', buttons: 1, clickCount: 1 });
    for (let i = 1; i <= 5; i++) await b.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y: from + ((to - tall / 2 - from) * i) / 5, button: 'left', buttons: 1 });
    await b.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y: to - tall / 2, button: 'left', clickCount: 1 });
    await b.until(`wp.data.select('core/block-editor').getBlocks()[0].attributes.options.startsWith('Green')`);
    check('editor: dragged to the top', (await data(`f[0].attributes.options`)) === 'Green\nInformation\nWorkshop\nInvoices\nRed\nBlue 10x15', await data(`f[0].attributes.options`));
    await inside(`d.querySelectorAll('.opforms-remove')[0].click()`);
    check('editor: taken away', await b.until(`wp.data.select('core/block-editor').getBlocks()[0].attributes.options.startsWith('Information')`));

    // Required, width, example and help, where they are.
    await data(`wp.data.dispatch('core/block-editor').selectBlock(f[1].clientId)`);
    await soon(`${field('Model')}.querySelector('.opforms-help')`);
    await b.run(`wp.data.dispatch('core/block-editor').stopTyping()`);
    const press = (words) => b.until(`(()=>{const x=[...document.querySelectorAll('button.components-toolbar-button')].find((e)=>e.textContent.trim()==='${words}');x?.click();return !!x;})()`);
    check('editor: required and width on the bar of the field', await press('Half width') && await press('Required') && await b.until(`(()=>{const a=wp.data.select('core/block-editor').getBlocks()[1].attributes;return a.half&&a.required;})()`), JSON.stringify([await data('f[1].attributes'), await b.run(`[...document.querySelectorAll('button.components-button')].map((e)=>e.className+':'+e.textContent)`)]));
    check('editor: half is half there too', await inside(`const f=${field('Model')};const p=getComputedStyle(f.parentElement);const w=f.parentElement.clientWidth-parseFloat(p.paddingLeft)-parseFloat(p.paddingRight);return f.offsetWidth<w*0.55&&f.offsetWidth>w*0.4&&${field('Subject')}.offsetWidth>w*0.98;`) === true);
    await inside(`${field('Model')}.querySelector('.opforms-example').focus()`);
    await write('AB-12');
    await inside(`${field('Model')}.querySelector('.opforms-help').focus()`);
    await write('On the back');
    check('editor: the example and the help are written in place', await b.until(`(()=>{const a=wp.data.select('core/block-editor').getBlocks()[1].attributes;return a.placeholder==='AB-12'&&a.help==='On the back';})()`), JSON.stringify(await data('f[1].attributes')));

    // Another kind: only the kind changes. Then back, for the checks that follow.
    await b.run(`wp.data.dispatch('core/interface').enableComplementaryArea('core','edit-post/block')`);
    const kind = (to) => b.until(`(()=>{const l=[...document.querySelectorAll('.block-editor-block-inspector label')].find((e)=>e.textContent.trim()==='Kind of field');const x=l&&document.getElementById(l.htmlFor);if(!x)return false;Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,'value').set.call(x,'${to}');x.dispatchEvent(new Event('change',{bubbles:true}));return true;})()`);
    const others = `(()=>{const {type,...rest}=wp.data.select('core/block-editor').getBlocks()[1].attributes;return JSON.stringify(rest);})()`;
    const kept = await b.run(others);
    await kind('tel');
    check('editor: another kind of field keeps its words', await b.until(`wp.data.select('core/block-editor').getBlocks()[1].attributes.type==='tel'`) && kept.includes('Model') && (await b.run(others)) === kept, `${kept} >>> ${await b.run(others)}`);
    await kind('text');
    await b.until(`wp.data.select('core/block-editor').getBlocks()[1].attributes.type==='text'`);

    // The panels of the form.
    await b.run(`wp.data.dispatch('core/block-editor').clearSelectedBlock();(wp.data.dispatch('core/interface')).enableComplementaryArea('core','edit-post/document')`);
    await b.until(`!![...document.querySelectorAll('.components-panel__body-toggle')].find((e)=>e.textContent.trim()==='Add a field')`);
    await panel('Add a field');
    await b.until(`document.querySelectorAll('.opforms-kinds button').length===14`);
    await b.run(`[...document.querySelectorAll('.opforms-kinds button')].find((e)=>e.textContent.includes('Several choices')).click()`);
    check('editor: a new field goes before the button, and works at once', await b.until(`(()=>{const f=wp.data.select('core/block-editor').getBlocks();return f.length===4&&f[2].attributes.type==='checkboxes'&&f[2].attributes.options.includes('\\n')&&f[3].name==='openplug/form-submit';})()`));
    await panel('Who gets the messages');
    await b.until(`!![...document.querySelectorAll('button')].find((e)=>e.textContent.trim()==='Add a rule')`);
    await button('Add a rule');
    check('editor: a rule starts from an answer that has none', await b.until(`(()=>{const r=wp.data.select('core/editor').getEditedPostAttribute('meta').openplug_form_settings.rules;return r.length===2&&r[1].field==='subject'&&r[1].is==='Information';})()`), JSON.stringify(await b.run(`wp.data.select('core/editor').getEditedPostAttribute('meta')`)));
    await b.run(`document.querySelectorAll('.opforms-rule')[1].querySelector('input').focus()`);
    await write('info@');
    await b.run(`document.activeElement.blur()`);
    check('editor: an address that is not one is told', await b.until(`!!document.querySelector('.opforms-wrong')?.textContent.includes('info@')`));
    await b.run(`(()=>{const i=document.querySelectorAll('.opforms-rule')[1].querySelector('input');i.focus();i.setSelectionRange(5,5);})()`);
    await write('example.test');

    // Preview and test of what is not saved yet.
    await panel('Try it');
    await b.until(`!![...document.querySelectorAll('button')].find((e)=>e.textContent.trim()==='Preview and test')`);
    await button('Preview and test');
    check('editor: the preview shows what is not saved', await b.until(`!!document.querySelector('iframe[name="opforms-preview"]')?.contentDocument?.body?.textContent.includes('Blue 10x15')`));
    await b.run(`[...document.querySelectorAll('.opforms-window button')].find((e)=>e.textContent==='Phone').click()`);
    check('editor: on a phone too', await b.until(`document.querySelector('iframe[name="opforms-preview"]').offsetWidth<=390`));
    mails();
    await button('Send a test');
    check('editor: the test says where it went, with the email', await b.until(`!!document.querySelector('.opforms-window .components-notice.is-success')&&!!document.querySelector('.opforms-window iframe.is-mail')`), await b.run(`document.querySelector('.opforms-window')?.textContent`));
    const sent = mails();
    // The rule of before, with the name its answer has now.
    check('editor: by the rules that are not saved yet', sent.length === 1 && [].concat(sent[0].to).join() === 'workshop@example.test' && sent[0].message.includes('Subject:\nWorkshop'), JSON.stringify(sent.map((m) => [m.to, m.message])));
    await b.run(`document.querySelector('.components-modal__header button').click()`);

    // Saved, and on the site.
    await b.run(`wp.data.dispatch('core/editor').savePost()`);
    await b.until(`!wp.data.select('core/editor').isSavingPost()&&!wp.data.select('core/editor').isEditedPostDirty()`);
    const saved = php(`return [\\OpenPlug\\Forms\\form_settings(${id}),\\OpenPlug\\Forms\\form_fields(${id}),\\OpenPlug\\Forms\\form_problems(${id})];`);
    check('editor: saved as it was on the screen', saved[0].rules.length === 2 && saved[0].rules[1].to === 'info@example.test' && saved[1].model.help === 'On the back' && saved[1].subject.options.startsWith('Information\nWorkshop') && saved[2].length === 1 && saved[2][0].includes('still has the two choices of the example'), JSON.stringify(saved).slice(0, 900));
    check('editor: no errors', b.errors.length === 0, b.errors.join('\n'));
  } finally {
    await b.close();
    php(`wp_delete_post(${id},true);return 1;`);
  }
}
