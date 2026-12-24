// Where a person could get stuck, or lose something without knowing. Called by test.mjs, on the same throwaway WordPress.
import { existsSync } from 'node:fs';
import { Browser, check, form, php, url } from './lib.mjs';
import { CHROME, open } from './browser.mjs';

const PAGE = '/wp-admin/admin.php?page=openplug-forms';
const b64 = (s) => `base64_decode('${Buffer.from(s).toString('base64')}')`;
const block = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
const make = (title, fields, settings) => php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'${title}','post_content'=>${b64(fields.map(block).join('\n'))}]));update_post_meta($i,'openplug_form_settings',json_decode(${b64(JSON.stringify(settings))},true));return $i;`);
const other = (name, code) => php(`file_put_contents(WPMU_PLUGIN_DIR.'/${name}.php',${b64(`<?php ${code}`)});return 1;`);
const gone = (...names) => php(`foreach(${JSON.stringify(names)} as $n)if(is_file(WPMU_PLUGIN_DIR."/$n.php"))unlink(WPMU_PLUGIN_DIR."/$n.php");return 1;`);
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

export async function easy({ admin, guest, mails, reset }) {
  reset(); mails();
  const made = [];
  const submit = async (id, fields) => { reset(); const r = await guest.post('/wp-json/openplug-forms/v1/submit', { form: id, seconds: '9', ...fields }, { headers: { accept: 'application/json' } }); try { return JSON.parse(r.text); } catch { return { status: r.status }; } };

  // Addresses with words in braces, in the automatic answer.
  const links = make('Links', [{ type: 'text', label: 'Name', name: 'name' }, { type: 'email', label: 'Email', name: 'email' }], { to: 'a@example.test', reply: true, reply_message: 'Hello {name}, https://shop.example/t?m={email}&n={name}&x={none}. Or (https://shop.example/u/{name}/end) and https://{name}/ or https://{email}/x, https://plain.example/a?b=1&c=2 write to help@shop.example {all}' });
  made.push(links);
  await submit(links, { 'fields[name]': 'Ann "O" <b> & co', 'fields[email]': 'v+1@example.test' });
  let html = mails()[1].html;
  const hrefs = [...html.matchAll(/<a href="([^"]*)"/g)].map((m) => m[1].replace(/&#038;|&amp;/g, '&'));
  check('an address with words in braces opens whole', hrefs[0] === 'https://shop.example/t?m=v%2B1%40example.test&n=Ann%20%22O%22%20%26%20co&x=%7Bnone%7D' && hrefs[1] === 'https://shop.example/u/Ann%20%22O%22%20%26%20co/end', JSON.stringify(hrefs));
  check('and is read as it was written', html.replace(/&#038;/g, '&amp;').includes('>https://shop.example/t?m=v+1@example.test&amp;n=Ann &quot;O&quot; &amp; co&amp;x={none}</a>.'), html.match(/Hello[\s\S]{0,400}/)?.[0]);
  check('the others too, but a visitor never chooses the site of a link', hrefs.includes('https://plain.example/a?b=1&c=2') && hrefs.includes('mailto:help@shop.example') && hrefs.length === 4, JSON.stringify(hrefs));

  const map = '<!-- wp:html --><iframe src="https://maps.example/x"></iframe><script>window.a=1</script><!-- /wp:html -->';
  const [where, title] = [php(`return wp_insert_post(wp_slash(['post_type'=>'page','post_status'=>'publish','post_title'=>'Find <em>us</em>','post_content'=>${b64(map)}]));`), 'Find <em>us</em>'];

  // A choice as WordPress writes it for people who may not write any HTML: networks, and hosts that forbid it.
  other('k', 'define("DISALLOW_UNFILTERED_HTML",true);');
  const strict = make('Strict', [{ type: 'text', label: 'Name', name: 'name' }], { to: 'office@example.test' });
  made.push(strict);
  const key = (await admin.open('/wp-admin/post-new.php')).text.match(/createNonceMiddleware\( "([a-z0-9]+)"/)?.[1];
  const saved = await admin.open(`/wp-json/wp/v2/openplug_form/${strict}`, { method: 'POST', headers: { 'x-wp-nonce': key, 'content-type': 'application/json' }, body: JSON.stringify({
    content: [{ type: 'text', label: 'Name &amp; surname', name: 'name' }, { type: 'radio', label: 'Subject', name: 'subject', options: 'Information\nSales & Marketing', value: 'Sales & Marketing' }, { type: 'text', label: 'Budget', name: 'budget', showIf: 'subject', showIs: 'Sales & Marketing', required: true }, { type: 'checkboxes', label: 'Of', name: 'of', options: 'Q&A\nR&D' }].map(block).join('\n'),
    meta: { openplug_form_settings: { to: 'office@example.test', rules: [{ field: 'subject', is: 'Sales & Marketing', to: 'sales@example.test', success: 'Sales & co answer' }] } },
  }) });
  check('the case is the real one', saved.status === 200 && php(`return get_post(${strict})->post_content;`).includes('Sales \\u0026amp; Marketing'), php(`return get_post(${strict})->post_content;`));
  html = php(`return do_shortcode('[opforms id="${strict}"]');`);
  check('a choice with "&" is printed as it is read', html.includes('value="Sales &amp; Marketing" checked') && html.includes('data-is="[&quot;Sales &amp; Marketing&quot;]"'), html.match(/<fieldset[\s\S]{0,600}/)?.[0]);
  let a = await submit(strict, { 'fields[name]': 'Ann', 'fields[subject]': 'Sales & Marketing', 'fields[budget]': '5', 'fields[of][]': 'R&D' });
  let sent = mails();
  check('and accepted, and the rule finds it', a.ok === true && a.message === 'Sales & co answer' && sent[0]?.to.join() === 'sales@example.test', JSON.stringify([a, sent[0]?.to]));
  check('the email says it in the same words', sent[0]?.message.includes('Subject:\nSales & Marketing') && sent[0].message.includes('Name & surname:\nAnn') && sent[0].message.includes('Of:\nR&D') && sent[0].html.includes('Sales &amp; Marketing') && !sent[0].html.includes('&amp;amp;'), sent[0]?.message);
  a = await submit(strict, { 'fields[name]': 'Ann', 'fields[subject]': 'Sales & Marketing' });
  check('the field that waits for it is asked for', a.ok === false && Object.keys(a.errors ?? {}).join() === 'budget', JSON.stringify(a));
  check('nothing to fix in that form', php(`return \\OpenPlug\\Forms\\form_problems(${strict});`).length === 0);
  check('a form without such signs has the version of before', php(`return \\OpenPlug\\Forms\\form_version(\\OpenPlug\\Forms\\form_fields(${links}));`) === php(`return substr(md5("name|text|\\nemail|email|\\n"),0,12);`));

  // A page with a map keeps it, whoever adds the form.
  const place = async () => {
    const text = (await admin.open(`${PAGE}&tab=forms&preview=${strict}`)).text;
    return (await admin.follow(await admin.post(`${PAGE}&tab=forms`, form(text, 'name="page_id"').filter(([k]) => k !== 'page_id').concat([['page_id', where]])))).text;
  };
  html = await place();
  const after = php(`$p=get_post(${where});$r=wp_get_post_revisions($p);return [$p->post_content,$p->post_title,$r?reset($r)->post_content:null];`);
  check('a map or a script on the page stays', html.includes('Your form is at the end of the page') && after[0] === `${map}\n\n<!-- wp:openplug/form {"id":${strict}} /-->` && after[1] === title, after[0]);
  check('in the copy of before too', after[2] === null || after[2] === after[0], after[2]);
  const cleaned = php(`$i=wp_insert_post(wp_slash(['post_type'=>'page','post_title'=>'C','post_content'=>'<script>1</script><iframe src="https://a.example/"></iframe>x']));$c=get_post($i)->post_content;wp_delete_post($i,true);return $c;`);
  check('and what others save is still cleaned', cleaned !== '' && !/<script|<iframe/.test(cleaned), cleaned);

  // Sites that write without blocks, and people who turned the visual editor off.
  other('c', 'add_filter("use_block_editor_for_post_type","__return_false",100);add_filter("use_block_editor_for_post","__return_false",100);add_filter("user_can_richedit","__return_false");');
  html = (await admin.open(`/wp-admin/post.php?post=${strict}&action=edit`)).text;
  check('a form opens with its fields where pages have no blocks', html.includes('block-editor-page') && html.includes('"richEditingEnabled":true'), html.match(/<body[^>]*class="[^"]*/)?.[0]);
  check('and pages stay as the site wants them', !(await admin.open(`/wp-admin/post.php?post=${where}&action=edit`)).text.includes('block-editor-page'));
  gone('c', 'k');

  // Each subject to its person, from the first steps.
  const step = `${PAGE}&tab=forms&new=subject`;
  html = (await admin.open(step)).text;
  check('one address for each subject, if one wants', ['Information', 'Quotes', 'Repairs', 'Invoices'].every((w, i) => html.includes(`<label for="opforms-each-${i}">${w}</label>`)) && !(await admin.open(`${PAGE}&tab=forms&new=contact`)).text.includes('opforms-each'));
  check('the title of the page is for visitors', /name="openplug_new\[title\]" value="Contact"/.test(html), html.match(/openplug_new\[title\]"[^>]*/)?.[0]);
  const forms = () => php(`return array_map('intval',get_posts(['post_type'=>'openplug_form','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']));`);
  const had = forms();
  const answer = async (changes) => admin.post(step, form((await admin.open(step)).text, 'name="ready"').filter(([k]) => !(k in changes)).concat(Object.entries(changes)));
  let r = await answer({ 'openplug_new[to]': 'office@example.test', 'openplug_new[each][2]': 'workshop@' });
  check('a wrong one is told by name, and nothing is made', r.status === 200 && r.text.includes('The address for “Repairs” is not complete') && r.text.includes('value="workshop@"') && forms().length === had.length, r.status);
  r = await answer({ 'openplug_new[to]': 'office@example.test', 'openplug_new[each][2]': 'workshop@example.test, boss@example.test' });
  const id = forms().find((i) => !had.includes(i));
  made.push(id);
  check('the rules are made with the form', JSON.stringify(php(`return get_post_meta(${id},'openplug_form_settings',true)['rules'];`)) === '[{"field":"subject","is":"Repairs","to":"workshop@example.test, boss@example.test","success":""}]');
  html = (await admin.follow(r)).text;
  check('the third step is there', /<li aria-current="step"><span>3<\/span>A test/.test(html) && html.includes('Last step: send yourself a test'));
  check('and who gets what', /With the answer “Repairs”<\/dt><dd>workshop@example\.test, boss@example\.test/.test(html) && /All the others<\/dt><dd>office@example\.test/.test(html) && html.includes('opforms_open=send'));
  mails();
  html = (await admin.follow(await admin.post(`${PAGE}&tab=forms`, form(html, 'value="test"')))).text;
  check('after the test all is done', html.includes('Done: your form works') && !html.includes('aria-current="step"') && html.includes('Test sent') && mails().length === 1);
  check('later the steps are gone', !(await admin.open(`${PAGE}&tab=forms&preview=${id}`)).text.includes('openplug-steps'));
  await submit(id, { 'fields[name]': 'Ann', 'fields[email]': 'v@example.test', 'fields[subject]': 'Repairs', 'fields[message]': 'x', 'fields[privacy]': '1' });
  check('a visitor who chooses Repairs writes to the workshop', mails()[0]?.to.join() === 'workshop@example.test,boss@example.test');
  html = (await admin.open(`${PAGE}&tab=forms&preview=${make('No rules', [{ type: 'radio', label: 'Topic &amp; more', name: 'topic', options: 'A\nB' }], { to: 'a@example.test' })}`)).text;
  made.push(forms()[0]);
  check('a form with choices and no rule says that it can', html.includes('Each choice of “Topic &amp; more” can go to its own address') && html.includes('Send each choice to the right person'));

  // A privacy policy nobody can read.
  const policy = php(`return [get_option('wp_page_for_privacy_policy'),get_privacy_policy_url()];`);
  php(`update_option('wp_page_for_privacy_policy',0);return 1;`);
  const contact = `${PAGE}&tab=forms&new=contact`;
  html = (await admin.open(contact)).text;
  check('without a privacy policy, the first steps say it', html.includes('Your site has no privacy policy page yet') && html.includes('options-privacy.php'));
  const plain = make('Plain', [{ type: 'text', label: 'Name', name: 'name' }, { type: 'checkbox', label: 'I have read the Privacy Policy, all of it', name: 'ok', required: true }], { to: 'a@example.test' });
  made.push(plain);
  const look = () => admin.open(`${PAGE}&tab=forms&preview=${plain}`).then((x) => x.text);
  check('and so does the page of the form', (await look()).includes('Your site has no privacy policy page yet'));
  const policyPage = php(`$i=wp_insert_post(['post_type'=>'page','post_status'=>'draft','post_title'=>'Privacy','post_content'=>'x']);update_option('wp_page_for_privacy_policy',$i);return $i;`);
  html = await look();
  check('a draft is offered', html.includes('Open the draft') && html.includes(`post=${policyPage}&#038;action=edit`));
  php(`wp_update_post(['ID'=>${policyPage},'post_status'=>'publish']);return 1;`);
  html = await look();
  const add = html.match(/href="([^"]*privacy=1[^"]*)"/)?.[1] ?? '';
  check('once it is there, one click adds the link', html.includes('The line about privacy has no link') && add !== '');
  check('only with its key', (await admin.open(add.replace(/_wpnonce=\w+/, '_wpnonce=0'))).status === 403 && !php(`return get_post(${plain})->post_content;`).includes('u003ca'));
  html = (await admin.follow(await admin.open(add ? `${add}&made=1` : PAGE))).text;
  check('the steps are still there after it', html.includes('Last step:'));
  const shown = php(`return do_shortcode('[opforms id="${plain}"]');`);
  check('and visitors can open it', html.includes('Now the line about privacy opens') && !html.includes('has no link') && /I have read the <a href="[^"]+">Privacy Policy<\/a>, all of it/.test(shown), shown.match(/<span>I have[\s\S]{0,200}/)?.[0]);
  check('with a page, the ready forms have the link and nothing to say', !(await admin.open(contact)).text.includes('has no privacy policy page'));
  php(`wp_delete_post(${policyPage},true);update_option('wp_page_for_privacy_policy',${JSON.stringify(policy[0])});return 1;`);

  // A person who reads the dashboard in another language: the emails are in the one of the site.
  other('l', 'add_filter("gettext_openplug-forms",function($t,$o){return "xx_XX"===determine_locale()?"XX".$o:$t;},10,2);add_filter("get_user_metadata",function($v,$i,$k){return "locale"===$k&&1===(int)$i?["xx_XX"]:$v;},10,3);');
  const spoken = make('Spoken', [{ type: 'text', label: 'Name', name: 'name' }, { type: 'textarea', label: 'Text', name: 'text' }, { type: 'email', label: 'Email', name: 'email' }, { type: 'checkbox', label: 'Ok', name: 'ok' }], { to: 'a@example.test', reply: true, reply_message: 'Hi {name}' });
  made.push(spoken);
  mails();
  html = (await admin.open(`${PAGE}&tab=forms&preview=${spoken}`)).text;
  html = (await admin.follow(await admin.post(`${PAGE}&tab=forms`, form(html, 'value="test"')))).text;
  sent = mails();
  check('a test in the language of the site, on a page in that of the person', html.includes('XXTest sent') && sent.length === 2 && !JSON.stringify(sent.map((m) => [m.subject, m.message, m.html])).includes('XX') && !/<p>XXThank you/.test(html), JSON.stringify(sent.map((m) => [m.subject, m.message])));
  await submit(spoken, { 'fields[name]': 'Ann', 'fields[text]': 'x' });
  mails();
  const entry = php(`return get_posts(['post_type'=>'openplug_entry','post_parent'=>${spoken},'numberposts'=>1])[0]->ID;`);
  html = (await admin.open(`${PAGE}&tab=messages&view=${entry}`)).text;
  const again = html.match(/href="([^"]*action=send[^"]*)"/)?.[1];
  await admin.follow(await admin.open(again ?? PAGE));
  sent = mails();
  check('an email sent again too', sent.length === 1 && !JSON.stringify([sent[0].subject, sent[0].message, sent[0].html]).includes('XX'), JSON.stringify([again, sent[0]?.subject]));
  gone('l');

  // A logo that mail programs do not show.
  const logo = php(`$a=wp_insert_attachment(['post_mime_type'=>'image/webp','post_title'=>'L','guid'=>home_url('/l.webp')],'l.webp');$o=(array)get_option('openplug_forms',[]);update_option('t_forms',$o);update_option('openplug_forms',['logo'=>$a,'tidy'=>1]+$o);return $a;`);
  html = (await admin.open(`${PAGE}&tab=settings`)).text;
  check('a logo nobody would see is told, next to it', html.includes('Many mail programs cannot show this picture'));
  php(`wp_delete_attachment(${logo},true);update_option('openplug_forms',get_option('t_forms'));delete_option('t_forms');return 1;`);
  check('and only then', !(await admin.open(`${PAGE}&tab=settings`)).text.includes('data-opforms-wrong'));

  const example = make('Example', [{ type: 'select', label: 'Menu', name: 'menu', options: 'First choice\nSecond choice' }], { to: 'a@example.test' });
  made.push(example);
  check('choices nobody has written are told', php(`return \\OpenPlug\\Forms\\form_problems(${example});`).join().includes('“Menu” still has the two choices of the example'));

  try { await onTheForm({ admin, mails, made }); } finally {
    php(`foreach(${JSON.stringify(made.filter(Boolean))} as $i)wp_delete_post($i,true);wp_delete_post(${where},true);foreach(get_posts(['post_type'=>'openplug_entry','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $i)wp_delete_post($i,true);return 1;`);
    reset(); mails();
  }
}

/** In the editor, as a person who has never seen it. */
async function onTheForm({ admin, mails, made }) {
  if (!existsSync(CHROME)) return;
  php(`global $wpdb;delete_user_meta(1,$wpdb->get_blog_prefix().'persisted_preferences');return 1;`);
  const id = make('New here', [{ type: 'text', label: 'Name', name: 'name' }, { type: 'select', label: 'Subject', name: 'subject', options: 'Information\nSales &amp; Marketing' }, { type: 'text', label: 'Which', name: 'which', showIf: 'subject', showIs: 'Information' }], { to: 'office@example.test' });
  made.push(id);
  php(`$p=get_post(${id});wp_update_post(wp_slash(['ID'=>${id},'post_content'=>$p->post_content."\\n".'<!-- wp:openplug/form-submit {"text":"Send"} /-->'."\\n".'<!-- wp:code --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->']));return 1;`);
  const b = await open();
  const canvas = `(document.querySelector('iframe[name="editor-canvas"]')?.contentDocument??document)`;
  const inside = (code) => b.run(`(()=>{const d=${canvas};${code}})()`);
  const store = `wp.data.select('core/block-editor')`;
  const blocks = (code) => b.run(`(()=>{const f=${store}.getBlocks();return ${code};})()`);
  const soon = (code) => b.until(`(()=>{const f=${store}.getBlocks();const d=${canvas};const r=(wp.data.select('core/editor').getEditedPostAttribute('meta')||{}).openplug_form_settings?.rules||[];return !!(${code});})()`);
  const click = (words, from = 'document') => b.until(`(()=>{const d=${canvas};const x=[...${from}.querySelectorAll('button')].find((e)=>e.textContent.trim()===${JSON.stringify(words)});x?.scrollIntoView();x?.click();return !!x;})()`);
  const pick = (which, label) => b.until(`(()=>{const s=document.querySelectorAll('.opforms-rule select')[${which}];const o=s&&[...s.options].find((x)=>x.text===${JSON.stringify(label)});if(!o)return false;Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,'value').set.call(s,o.value);s.dispatchEvent(new Event('change',{bubbles:true}));return true;})()`);
  const load = async (more = '') => { await b.send('Page.navigate', { url: `${url}/wp-admin/post.php?post=${id}&action=edit${more}` }); await sleep(500); return b.until(`window.wp?.data?.select('core/block-editor')?.getBlocks().length>3`); };
  try {
    await b.send('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1200, deviceScaleFactor: 1, mobile: false });
    for (const [name, value] of Object.entries(admin.cookies)) await b.send('Network.setCookie', { name, value, url });
    // The logo, chosen and then put back.
    const [png, webp] = php(`$m=function($t){return wp_insert_attachment(['post_mime_type'=>"image/$t",'post_title'=>$t],"logo-test.$t");};return [$m('png'),$m('webp')];`);
    await b.send('Page.navigate', { url: `${url}${PAGE}&tab=settings` });
    await b.until(`document.readyState==='complete'&&!!window.wp?.media&&!!document.querySelector('iframe.opforms-mail')?.contentDocument?.querySelector('table table td')`);
    const choose = (n) => b.run(`(async()=>{await wp.media.attachment(${n}).fetch();const i=document.querySelector('input[name="openplug_forms[logo]"]');i.value=${n};i.dispatchEvent(new Event('input',{bubbles:true}));})()`);
    const state = () => b.run(`[document.querySelector('iframe.opforms-mail').contentDocument.querySelector('table table td').innerHTML.includes('logo-test.png'),!!document.querySelector('[data-opforms-wrong]'),document.querySelector('input[name="openplug_forms[logo]"]').value].join()`);
    await choose(png);
    const right = await state();
    await choose(webp);
    const wrong = await state();
    await b.run(`document.querySelector('input[name="openplug_forms[logo]"]').form.reset()`);
    await sleep(200);
    const back = await state();
    php(`wp_delete_attachment(${png},true);wp_delete_attachment(${webp},true);return 1;`);
    check('the logo chosen is in the example at once, a wrong one is told, and discarding goes back', right === `true,false,${png}` && wrong === `false,true,${webp}` && ['false,false,0', 'false,false,'].includes(back), JSON.stringify([right, wrong, back]));

    await load();
    check('first time: the fields to add are in sight', await b.until(`document.querySelectorAll('.opforms-kinds button').length===19`));
    await b.run(`wp.data.dispatch('core/preferences').set('core/edit-post','welcomeGuide',false);wp.data.dispatch('core/preferences').set('core','enableChoosePatternModal',false)`);
    check('opening a form changes nothing', await b.run(`!wp.data.select('core/editor').isEditedPostDirty()`) === true);

    // The big plus.
    await b.until(`(()=>{const x=document.querySelector('.editor-document-tools__inserter-toggle');x?.click();return !!x;})()`);
    await b.until(`document.querySelectorAll('.block-editor-inserter__panel-title').length>0`);
    await b.until(`[...document.querySelectorAll('.block-editor-block-types-list__item-title')].some((e)=>e.textContent.trim()==='Code')`); // They come a few at a time.
    const plus = await b.run(`[[...document.querySelectorAll('.block-editor-inserter__panel-title')].map((e)=>e.textContent.trim()),[...document.querySelectorAll('.block-editor-block-types-list__item-title')].map((e)=>e.textContent.trim())]`);
    check('the plus starts from the fields', plus[0]?.[0] === 'Form fields' && plus[1]?.slice(0, 3).join() === 'Text,Email,Phone' && plus[1].includes('Hidden value') && !plus[1].includes('Form field'), JSON.stringify(plus));
    check('with a few blocks more, and those the form has already', plus[1]?.includes('Heading') && plus[1].includes('Code') && !plus[1].includes('Calendar') && plus[1].filter((x) => x === 'File').length === 1 && plus[1].length < 36, JSON.stringify(plus));
    await b.run(`document.querySelector('.editor-document-tools__inserter-toggle').click()`);

    // A field that is duplicated is another field.
    await blocks(`(wp.data.dispatch('core/block-editor').duplicateBlocks([f[1].clientId,f[2].clientId]),1)`);
    check('a copy has a name of its own, and what came along follows it', await soon(`f[3].attributes.name==='subject_2'&&f[4].attributes.name==='which_2'&&f[4].attributes.showIf==='subject_2'&&f[1].attributes.name==='subject'&&f[2].attributes.showIf==='subject'`), JSON.stringify(await blocks(`f.map((x)=>x.attributes)`)));
    await blocks(`(wp.data.dispatch('core/block-editor').updateBlockAttributes(f[3].clientId,{label:'Department',options:'Repairs\\nSales'}),wp.data.dispatch('core/block-editor').moveBlocksToPosition([f[3].clientId],'','',0),wp.data.dispatch('core/block-editor').clearSelectedBlock(),wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/document'),1)`);
    await b.until(`(()=>{const x=[...document.querySelectorAll('.components-panel__body-toggle')].find((e)=>e.textContent.trim()==='Who gets the messages');if(x&&x.getAttribute('aria-expanded')!=='true')x.click();return !!x;})()`);
    await click('Add a rule');
    await soon(`r.length===1`);
    await pick(0, 'Department');
    check('it can be chosen in a rule', await soon(`r[0].field==='subject_2'`) && await b.until(`document.querySelectorAll('.opforms-rule select')[0].selectedOptions[0].text==='Department'&&[...document.querySelectorAll('.opforms-rule select')[1].options].some((o)=>o.text==='Repairs')`), await b.run(`JSON.stringify(wp.data.select('core/editor').getEditedPostAttribute('meta'))`));
    await pick(1, 'Repairs');
    await b.run(`document.querySelector('.opforms-rule input').focus()`);
    await b.send('Input.insertText', { text: 'workshop@example.test' });
    // Two without a name, with the same label, and one of them before a field that has its name.
    await blocks(`(wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('openplug/form-field',{type:'select',label:'Subject',options:'X\\nY'}),0,'',false),1)`);
    check('a new field above does not take the name of another', await soon(`f[0].attributes.name==='subject_3'&&f.some((x)=>x.attributes.name==='subject'&&x.attributes.options.startsWith('Information'))`), JSON.stringify(await blocks(`f.map((x)=>x.attributes.name)`)));

    // Rules left empty do not move the others.
    await click('Add a rule');
    await soon(`r.length===2`);
    await b.run(`(()=>{const m=wp.data.select('core/editor').getEditedPostAttribute('meta').openplug_form_settings;wp.data.dispatch('core/editor').editPost({meta:{openplug_form_settings:{...m,rules:[{field:'',is:'',to:'',success:''},m.rules[0]]}}});})()`);
    await b.until(`(()=>{const x=[...document.querySelectorAll('.components-panel__body-toggle')].find((e)=>e.textContent.trim()==='Try it');if(x&&x.getAttribute('aria-expanded')!=='true')x.click();return !!x;})()`);
    await click('Preview and test');
    await b.until(`!!document.querySelector('.opforms-sizes select')`);
    const tries = await b.run(`(()=>{const s=document.querySelector('.opforms-sizes select');Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,'value').set.call(s,s.options[1]?.value);s.dispatchEvent(new Event('change',{bubbles:true}));return [...s.options].map((o)=>o.text);})()`);
    mails();
    await click('Send a test');
    await b.until(`!!document.querySelector('.opforms-window .components-notice')`);
    const sent = mails();
    check('the test of an answer goes where that answer goes', tries.length === 2 && tries[1].includes('Repairs') && [].concat(sent[0]?.to).join() === 'workshop@example.test' && sent[0].message.includes('Repairs'), JSON.stringify([tries, sent.map((m) => m.to)]));
    await b.run(`document.querySelector('.components-modal__header button').click()`);

    // Add a field, where one looks for it, and a list pasted over the example.
    check('"Add a field" is under the last one', await b.until(`(()=>{const x=${canvas}.querySelector('[data-type="openplug/form-submit"] .opforms-add');x?.click();return !!x;})()`));
    await b.until(`document.querySelectorAll('.opforms-menu .opforms-kinds button').length===19`);
    await b.run(`[...document.querySelectorAll('.opforms-menu .opforms-kinds button')].find((e)=>e.textContent.trim()==='Menu').click()`);
    check('the new one goes there, ready to be written', await soon(`(()=>{const i=f.findIndex((x)=>x.name==='openplug/form-submit');return f[i-1].attributes.type==='select'&&f[i-1].attributes.label==='Menu'&&${store}.getSelectedBlockClientId()===f[i-1].clientId;})()`) && await b.until(`!document.querySelector('.opforms-menu')`), JSON.stringify(await blocks(`f.map((x)=>x.attributes.label)`)));
    const paste = (row, text, whole = true) => inside(`const i=d.querySelectorAll('.opforms-choices input')[${row}];i.focus();${whole ? 'i.select()' : 'i.setSelectionRange(0,0)'};const t=new DataTransfer();t.setData('text/plain',${JSON.stringify(text)});i.dispatchEvent(new ClipboardEvent('paste',{clipboardData:t,bubbles:true,cancelable:true}))`);
    await soon(`d.querySelectorAll('.opforms-choices input').length===2`);
    await paste(0, 'Rome\nMilan\nTurin');
    check('a pasted list takes the place of the example', await soon(`f.some((x)=>x.attributes.options==='Rome\\nMilan\\nTurin')`), JSON.stringify(await blocks(`f.map((x)=>x.attributes.options)`)));
    await soon(`d.querySelectorAll('.opforms-choices input').length===3`);
    await paste(1, 'Naples\nBari');
    check('and of what is selected', await soon(`f.some((x)=>x.attributes.options==='Rome\\nNaples\\nBari\\nTurin')`), JSON.stringify(await blocks(`f.map((x)=>x.attributes.options)`)));
    await soon(`d.querySelectorAll('.opforms-choices input').length===4`);
    await paste(0, 'Pisa\nSiena', false);
    check('but not of what is not', await soon(`f.some((x)=>x.attributes.options==='Rome\\nPisa\\nSiena\\nNaples\\nBari\\nTurin')`), JSON.stringify(await blocks(`f.map((x)=>x.attributes.options)`)));
    await blocks(`(wp.data.dispatch('core/block-editor').selectBlock(f.find((x)=>x.attributes.name==='subject').clientId),1)`);
    check('a choice with "&" is read as visitors read it', await soon(`d.querySelectorAll('.opforms-choices input')[1]?.value==='Sales & Marketing'`));

    // Saved: the names of the editor are those of the site.
    await b.run(`wp.data.dispatch('core/editor').savePost()`);
    await b.until(`!wp.data.select('core/editor').isSavingPost()&&!wp.data.select('core/editor').isEditedPostDirty()`);
    const fields = php(`return array_map(function($f){return $f['label'];},\\OpenPlug\\Forms\\form_fields(${id}));`);
    check('the site knows them by the same names', fields.subject_2 === 'Department' && fields.subject === 'Subject' && fields.subject_3 === 'Subject' && fields.menu === 'Menu', JSON.stringify(fields));

    // From the page of the form, straight to who gets the messages. Also on a phone.
    await b.send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
    await load('&opforms_open=send');
    check('a button of our page opens the right panel, on a phone too', await b.until(`(()=>{const r=document.querySelector('.opforms-rules')?.getBoundingClientRect();return !!r&&r.width>200&&r.top>=0&&r.top<700;})()`), JSON.stringify(await b.run(`(()=>{const r=document.querySelector('.opforms-rules')?.getBoundingClientRect();return r&&[r.top,r.left,r.width];})()`)));
    check('no errors in the editor', b.errors.length === 0, b.errors.join('\n'));
  } finally {
    await b.close();
  }
}
