import { existsSync, readdirSync } from 'node:fs';
import { Browser, check, finish, form, path, php, settingsPages, suite, uninstall, url } from './lib.mjs';
import { security } from './security.mjs';
import { visitors } from './visitors.mjs';
import { browser } from './browser.mjs';
import { start } from './start.mjs';
import { editor } from './editor.mjs';
import { easy } from './easy.mjs';
import { care } from './care.mjs';
import { imports } from './imports.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-forms';
const SETTINGS = `${PAGE}&tab=settings`;
const LIST = `${PAGE}&tab=messages`;
const admin = new Browser();
const guest = new Browser();
await admin.login();
php(`foreach(get_posts(['post_type'=>'openplug_entry','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $i)wp_delete_post($i,true);return 1;`);
await settingsPages(admin, PAGE, 'openplug_forms');
await suite(admin, 'openplug-forms', { old: 'edit.php?post_type=openplug_form' });
// Messages are caught before they leave, and written to an option: the plain text as "message", the tidy one as "html".
php(`wp_mkdir_p(WPMU_PLUGIN_DIR);file_put_contents(WPMU_PLUGIN_DIR.'/m.php','<?php add_filter("pre_wp_mail",function($r,$a){if("throw"===get_option("t_fail"))throw new Error("Email is broken");if("die"===get_option("t_fail"))exit;if(get_option("t_fail"))return false;foreach($a["attachments"] as &$f)$f=is_file($f);$m=new stdClass;$m->AltBody="";do_action_ref_array("phpmailer_init",[&$m]);$h=preg_grep("/^content-type: text\\/html/i",(array)$a["headers"]);if($h&&$m->AltBody!==""){$a["html"]=$a["message"];$a["message"]=$m->AltBody;$a["headers"]=array_values(array_diff((array)$a["headers"],$h));}$l=get_option("t_mail",[]);$l[]=$a;update_option("t_mail",$l);return true;},10,2);');return 1;`);
const mails = () => php(`$l=get_option('t_mail',[]);delete_option('t_mail');return $l;`);
const reset = () => php(`global $wpdb;$wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%openplug_forms%'");return 1;`);

const block = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
const content = [
  block({ type: 'text', label: 'Name', required: true }), block({ type: 'email', label: 'Email', required: true }),
  `<!-- wp:group --><div class="wp-block-group">${block({ type: 'select', label: 'Topic', options: 'One\nTwo "x"' })}</div><!-- /wp:group -->`,
  block({ type: 'checkboxes', label: 'Interests', options: 'A\nB\nC' }), block({ type: 'number', label: 'Âge', min: '18', max: '99' }), block({ type: 'date', label: 'When' }),
  block({ type: 'file', label: 'Attachment' }), block({ type: 'textarea', label: 'Message' }), block({ type: 'text', label: 'Name' }),
  block({ type: 'checkbox', label: 'I accept the <a href="/privacy">privacy policy</a>', required: true }), block({ type: 'hidden', label: 'Source', value: 'site' }),
].join('\n');
const id = php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'Contact','post_content'=>base64_decode('${Buffer.from(content).toString('base64')}')]));update_post_meta($i,'openplug_form_settings',['to'=>'a@example.test, b@example.test','subject'=>'From {name}: {topic}','reply'=>true,'reply_message'=>"Hello {name}\\n{all}",'success'=>'Thanks!']);return $i;`);
const link = php(`return get_permalink(wp_insert_post(['post_type'=>'page','post_title'=>'Write to us','post_status'=>'publish','post_content'=>'<!-- wp:openplug/form {"id":${id}} /-->']));`);
const page = (await guest.open(link)).text;
check('form on the page', page.includes('class="openplug-form"') && page.includes('assets/form.js') && page.includes('assets/form.css'));
check('button added when missing', /<button type="submit"[^>]*>Send/.test(page));
check('labels tied to fields', [...page.matchAll(/<label for="(opform-[^"]+)"/g)].every((m) => page.includes(`id="${m[1]}"`)));
check('same labels get different names', page.includes('name="fields[name]"') && page.includes('name="fields[name_2]"'));
check('shortcode', php(`return strpos(do_shortcode('[opforms id="${id}"]'),'<form')===0;`));

const base = { form: id, seconds: '9', 'fields[name]': "D'Angelo <b>x</b>", 'fields[email]': 'visitor@example.test', 'fields[topic]': 'Two "x"', 'fields[age]': '30', 'fields[when]': '2026-12-24', 'fields[message]': 'Line 1\nLine 2 \\ "q"', 'fields[i_accept_the_privacy_policy]': '1', 'fields[source]': 'other' };
const names = [...page.matchAll(/name="(fields\[[^"]+\])"/g)].map((m) => m[1].replace('[]', ''));
check('names as expected', Object.keys(base).filter((k) => k.startsWith('fields')).every((k) => names.includes(k)), names);
const send = async (changes = {}, options = {}) => {
  const data = new FormData();
  for (const [k, v] of Object.entries({ ...base, ...changes })) if (v !== null) [].concat(v).forEach((x) => (x instanceof File ? data.append(k, x) : data.append(k, String(x))));
  const r = await guest.post('/wp-json/openplug-forms/v1/submit', data, { headers: { accept: 'application/json', referer: link }, ...options });
  try { return { ...r, json: JSON.parse(r.text) }; } catch { return r; }
};
const count = () => php(`return (int)wp_count_posts('openplug_entry')->publish;`);
let r = await send({ 'fields[interests][]': ['A', 'C', 'Z'], 'fields[attachment]': new File(['%PDF-1.4\n%âãÏÓ\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF'], 'My file.pdf', { type: 'application/pdf' }) });
check('accepted', r.json?.ok === true && r.json.message === 'Thanks!', r.text);
let sent = mails();
check('notification', sent[0]?.to.join() === 'a@example.test,b@example.test' && sent[0].subject === `From D'Angelo x: Two "x"` && sent[0].headers[0] === 'Reply-To: visitor@example.test' && sent[0].attachments['My-file.pdf'] === true, JSON.stringify(sent[0]));
check('text of the notification', sent[0]?.message.includes('Line 1\nLine 2 \\ "q"') && sent[0].message.includes('Interests:\nA, C') && !sent[0].message.includes('Z') && sent[0].message.includes(link), sent[0]?.message);
check('answer to the visitor', sent[1]?.to === 'visitor@example.test' && sent[1].message.startsWith("Hello D'Angelo x"), JSON.stringify(sent[1]));
check('tidy too, with everything written by the visitor escaped', sent[0].html.includes('Two &quot;x&quot;') && sent[0].html.includes('mailto:visitor@example.test') && !sent[0].html.includes('<b>x') && sent[1].html.includes('Hello D&#039;Angelo x') && !sent[1].html.includes('mailto:'), sent[0].html);
const entry = php(`$p=get_posts(['post_type'=>'openplug_entry'])[0];return [$p->ID,\\OpenPlug\\Forms\\entry_rows($p->ID)];`);
check('entry kept as written', entry[1].message?.value === 'Line 1\nLine 2 \\ "q"' && entry[1].age.value === '30', JSON.stringify(entry[1]));
const view = await admin.follow(await admin.open(`/wp-admin/post.php?post=${entry[0]}&action=edit`));
check('message page', view.text.includes('Two &quot;x&quot;') && view.text.includes('My-file.pdf') && view.text.includes('Sent to a@example.test, b@example.test') && view.text.includes('mailto:visitor@example.test?subject=') && !view.text.includes('id="publish"'));
const file = view.text.match(/href="([^"]*openplug_forms_file[^"]*)"/)?.[1];
const pdf = await admin.open(file);
check('file opens for the admin', pdf.text.startsWith('%PDF'), `${file} ${pdf.status} ${pdf.text.slice(0, 200)}`);
check('file closed to others', !(await guest.open(file)).text.startsWith('%PDF'));
check('list', (await admin.open(LIST)).text.includes('Download as a spreadsheet') && (await admin.open(`${LIST}&form=${id}`)).text.includes(`id="item-${entry[0]}"`));
check('other form filter is empty', !(await admin.open(`${LIST}&form=99999`)).text.includes(`id="item-${entry[0]}"`));

r = await send({ 'fields[email]': 'no', 'fields[name]': '', 'fields[age]': '5', 'fields[when]': '2026-02-31', 'fields[topic]': 'Three', 'fields[i_accept_the_privacy_policy]': null, 'fields[attachment]': new File(['<?php echo 1;'], 'x.php') });
check('mistakes told one by one', r.status === 422 && ['name', 'email', 'age', 'when', 'topic', 'i_accept_the_privacy_policy', 'attachment'].every((k) => r.json.errors[k]), r.text);
r = await send({ 'fields[attachment]': new File(['<?php echo 1;'], 'x.jpg') });
check('fake picture refused', r.status === 422 && r.json.errors.attachment, r.text);
check('nothing kept after a mistake', count() === 1 && readdirSync(`${path}/wp-content/uploads/openplug-forms`).filter((f) => f.endsWith('.pdf')).length === 1);
reset(); mails();
await send({ contact_me_by_fax: 'x' });
await send({ seconds: '0.4' });
await send({ 'fields[message]': 'http://a http://b http://c http://d' });
check('spam gets thanks and no email', count() === 1 && mails().length === 0);
const spam = () => php(`return array_values(get_posts(['post_type'=>'openplug_entry','post_status'=>'openplug_spam','fields'=>'ids','numberposts'=>-1]));`);
check('spam is kept apart', spam().length === 3);
let html = (await admin.open(LIST)).text;
check('spam is not among the entries', /status=spam[^>]*>Spam <span>3</.test(html) && !spam().some((i) => html.includes(`id="item-${i}"`)));
html = (await admin.open(`${LIST}&status=spam`)).text;
check('spam list', html.includes('deleted after 30 days') && spam().every((i) => html.includes(`id="item-${i}"`)));
const link1 = (text, what, i) => text.match(new RegExp(`href="([^"]*action=${what}&[^"]*item=${i}&[^"]*)"`))?.[1];
const good = spam()[0];
check('others cannot move messages', (await guest.open(link1(html, 'ham', good))).status !== 200 && spam().length === 3);
const back = await admin.follow(await admin.open(link1(html, 'ham', good)));
let late = mails();
check('taken out of spam, with its email', back.text.includes('1 message taken out of Spam') && spam().length === 2 && count() === 2 && late.length === 1 && late[0].to.join() === 'a@example.test,b@example.test', JSON.stringify(late));
html = (await admin.open(LIST)).text;
check('new messages counted and marked', html.includes('>1 new message<') && html.includes('>New</span>') && html.includes('>Received<') && html.includes(' ago</time>'));
html = (await admin.open(`${LIST}&view=${good}`)).text;
check('read once opened', !html.includes(' new message') && php(`return \\OpenPlug\\Forms\\count_messages('new');`) === 0 && html.includes('Send again'));
await admin.follow(await admin.open(link1(html, 'send', good)));
check('sent again', mails().length === 1);
php(`update_option('t_fail',1);return 1;`);
html = (await admin.follow(await admin.open(link1(html, 'send', good)))).text;
check('says when the email does not leave', html.includes('could not be sent') && html.includes('>Not sent<') && (await admin.open(LIST)).text.includes('>Email not sent</span>'));
php(`delete_option('t_fail');wp_trash_post(${good});wp_untrash_post(${good});return 1;`);
check('back from the Trash as an entry', php(`return get_post_status(${good});`) === 'publish');
const bulk = async (action, ids, from) => {
  const text = (await admin.open(from)).text;
  const nonce = text.match(/name="_wpnonce" value="([^"]+)"/)[1];
  return admin.follow(await admin.open(`${LIST}&_wpnonce=${nonce}&action=${action}&action2=-1&${ids.map((i) => `item[]=${i}`).join('&')}`, { headers: { referer: url + from } }));
};
check('bulk: to spam', (await bulk('spam', [good], LIST)).text.includes('1 message moved to Spam') && spam().length === 3 && count() === 1);
php(`wp_delete_post(${good},true);return 1;`);
reset();
r = await send({ 'fields[name]': '=HYPERLINK("x")\r\nBcc: evil@example.test' });
sent = mails();
check('no way into the headers', !/[\r\n]/.test(sent[0].subject) && sent[0].headers.length === 1, JSON.stringify(sent[0]));
const csv = (await admin.open((await admin.open(LIST)).text.match(/href="([^"]*openplug_forms_export[^"]*)"/)[1])).text;
check('CSV without formulas', csv.includes(`"'=HYPERLINK(""x"")`) && csv.includes('Âge'), csv.slice(0, 400));
check('CSV closed to others', (await guest.open('/wp-admin/admin-post.php?action=openplug_forms_export')).status !== 200);
r = await guest.post('/wp-json/openplug-forms/v1/submit', base, { headers: { accept: 'text/html,application/xhtml+xml', referer: link } });
check('works without JavaScript', r.status === 303 && r.to.includes('opform_sent=1') && (await guest.open(r.to)).text.includes('Thanks!'), `${r.status} ${r.to}`);
r = await guest.post('/wp-json/openplug-forms/v1/submit', base, { headers: { accept: 'text/html', referer: 'https://evil.test/' } });
check('never leads to other sites', r.to.startsWith(url), r.to);
reset();
php(`update_option('t_fail',1);$s=\\OpenPlug\\Forms\\form_settings(${id});$s['store']=false;update_post_meta(${id},'openplug_form_settings',$s);return 1;`);
r = await send();
check('says when nothing worked', r.status === 500 && r.json.ok === false, r.text);
php(`delete_option('t_fail');return 1;`);
reset();
mails();
let limited = 0;
for (let i = 0; i < 12; i++) limited += (await send({ 'fields[name]': 'x' })).status === 429 ? 1 : 0;
check('limit for each connection', limited === 2, limited);
check('answers to the same address are limited', mails().filter((m) => m.to === 'visitor@example.test').length <= 3);

check('forms closed to guests', (await guest.open('/wp-json/wp/v2/openplug_form')).status === 401 && (await guest.open(`/wp-json/wp/v2/openplug_form/${id}`)).status === 401);
check('entries not in the API', (await guest.open('/wp-json/wp/v2/openplug_entry')).status === 404);
const rest = php(`$q=new WP_REST_Request('POST','/wp/v2/openplug_form/${id}');$q->set_body_params(['meta'=>['openplug_form_settings'=>['to'=>'x@example.test, bad','success'=>'Done','redirect'=>'javascript:alert(1)','store'=>true,'reply'=>false,'subject'=>'','reply_subject'=>'','reply_message'=>'']]]);$r=rest_do_request($q);return [$r->get_status(),get_post_meta(${id},'openplug_form_settings',true)];`);
check('settings saved from the editor', rest[0] === 200 && rest[1].to === 'x@example.test' && rest[1].redirect === '', JSON.stringify(rest));
const personal = php(`$e=apply_filters('wp_privacy_personal_data_exporters',[])['openplug-forms']['callback']('VISITOR@example.test',1);$d=apply_filters('wp_privacy_personal_data_erasers',[])['openplug-forms']['callback']('visitor@example.test',1);return [count($e['data']),$d];`);
check('personal data export and erase', personal[0] === 6 && personal[1].items_removed === 6 && count() === 0, JSON.stringify(personal));
check('file erased too', readdirSync(`${path}/wp-content/uploads/openplug-forms`).filter((f) => f.endsWith('.pdf')).length === 0);
await admin.save(SETTINGS, 'openplug_forms', { days: 30 });
php(`$i=\\OpenPlug\\Forms\\store_entry(${id},['a'=>['label'=>'A','type'=>'text','value'=>'v','file'=>'']],'');wp_update_post(['ID'=>$i,'post_date'=>'2020-01-01 00:00:00','post_date_gmt'=>'2020-01-01 00:00:00']);do_action('openplug_forms_daily');return 1;`);
check('old entries deleted', count() === 0);
await admin.save(SETTINGS, 'openplug_forms', { days: 0 });
php(`foreach([10,40] as $d){$i=\\OpenPlug\\Forms\\store_entry(${id},['a'=>['label'=>'A','type'=>'text','value'=>'v','file'=>'']],'','openplug_spam');$t=gmdate('Y-m-d H:i:s',time()-$d*DAY_IN_SECONDS);$GLOBALS['wpdb']->update($GLOBALS['wpdb']->posts,['post_date'=>$t,'post_date_gmt'=>$t],['ID'=>$i]);clean_post_cache($i);}do_action('openplug_forms_daily');return 1;`);
check('old spam deleted, recent kept', spam().length === 1);

// Fields that depend on other answers.
reset();
const rules = [
  block({ type: 'radio', label: 'Answer', name: 'answer', options: 'By email\nBy phone' }),
  block({ type: 'tel', label: 'Phone', name: 'phone', required: true, showIf: 'answer', showIs: 'By phone' }),
  block({ type: 'text', label: 'Best time', name: 'best', required: true, showIf: 'phone' }),
  block({ type: 'text', label: 'Lost', name: 'lost', required: true, showIf: 'gone' }),
  block({ type: 'text', label: 'A', name: 'a', showIf: 'b' }), block({ type: 'text', label: 'B', name: 'b', showIf: 'a' }),
].join('\n');
const id2 = php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'Rules','post_content'=>base64_decode('${Buffer.from(rules).toString('base64')}')]));update_post_meta($i,'openplug_form_settings',['to'=>'a@example.test']);return $i;`);
html = php(`return do_shortcode('[opforms id="${id2}"]');`);
check('rules reach the page', html.includes('data-if="answer" data-is="[&quot;By phone&quot;]" data-required') && !/<input type="tel"[^>]* required/.test(html) && /name="fields\[answer\]"/.test(html), html.slice(0, 1200));
const ask = async (fields) => JSON.parse((await guest.post('/wp-json/openplug-forms/v1/submit', { form: id2, seconds: '9', ...fields }, { headers: { accept: 'application/json' } })).text);
let a = await ask({ 'fields[answer]': 'By phone', 'fields[lost]': 'x' });
check('a shown field is required', !a.ok && a.errors.phone && !a.errors.best, JSON.stringify(a));
a = await ask({ 'fields[answer]': 'By phone', 'fields[phone]': '0444 123456', 'fields[lost]': 'x' });
check('and so on, one after the other', !a.ok && a.errors.best && !a.errors.phone, JSON.stringify(a));
a = await ask({ 'fields[answer]': 'By email' });
check('a lost rule shows the field', !a.ok && Object.keys(a.errors).join() === 'lost', JSON.stringify(a));
mails();
a = await ask({ 'fields[answer]': 'By email', 'fields[lost]': 'x' });
late = mails();
check('a hidden field is not missing', a.ok && late[0].message.includes('By email') && !late[0].message.includes('Phone'), JSON.stringify([a, late]));
a = await ask({ 'fields[answer]': 'By email', 'fields[phone]': '0444 123456', 'fields[lost]': 'x' });
check('written without JavaScript, still kept', a.ok && mails()[0].message.includes('0444 123456'));

// Style from the block.
const styled = (a) => php(`return do_blocks('<!-- wp:openplug/form '.base64_decode('${Buffer.from(JSON.stringify({ id: id2, ...a })).toString('base64')}').' /-->');`);
html = styled({});
check('no style of its own if nothing is chosen', !/<(form|button)[^>]* style=/.test(html) && !/openplug-form__submit[^>]*style=/.test(html));
html = styled({ backgroundColor: 'contrast', gap: 'var:preset|spacing|40', fieldBackground: '#112233', fieldBorderColor: 'var:preset|color|accent-1', fieldBorder: 3, fieldRadius: 0, labelSize: 'var:preset|font-size|small', labelWeight: '700', buttonBackground: 'var:preset|color|base', buttonRadius: 12, buttonAlign: 'full' });
check('style reaches fields, labels and button', ['--opforms-gap:var(--wp--preset--spacing--40);', '--opforms-background:#112233;', '--opforms-border-color:var(--wp--preset--color--accent-1);', '--opforms-border:3px;', '--opforms-radius:0px;', '--opforms-label-size:var(--wp--preset--font-size--small);', '--opforms-label-weight:700;'].every((x) => html.includes(x)) && /<button[^>]*style="background-color:var\(--wp--preset--color--base\);border-color:var\(--wp--preset--color--base\);border-radius:12px;width:100%;"/.test(html) && html.includes('has-contrast-background-color'), html.slice(0, 900));
html = styled({ fieldBackground: 'red;position:fixed', fieldText: '"><script>', gap: 'url(//evil)', fieldRadius: 99999, labelWeight: '1;x', buttonAlign: 'x;y' });
check('nothing else gets into the style', !/position|script>|evil|1;x|x;y/.test(html.split('<form')[1].split('>')[0]) && html.includes('--opforms-radius:100px;'), html.slice(0, 600));
check('the button of WordPress is loaded', (await guest.open(link)).text.includes('blocks/button/style') || /:where\(\.wp-block-button__link\)/.test((await guest.open(link)).text));
check('new page with the form in it', new RegExp(`wp:openplug.{0,2}/form \\{\\\\+"id\\\\+":${id2}\\}`).test((await admin.open(`/wp-admin/post-new.php?post_type=page&openplug_form=${id2}`)).text));

// Ready-made forms.
const ready = php(`$r=[];foreach(WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $p)if(strpos($p['name'],'openplug-forms/')===0){$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>$p['title'],'post_content'=>$p['content']]));$r[$p['title']]=[$i,array_keys(\\OpenPlug\\Forms\\form_fields($i)),\\OpenPlug\\Forms\\render_form($i)];}return $r;`);
check('ready-made forms', Object.keys(ready).length === 41 && Object.values(ready).every(([, names, out]) => names.length > 2 && !names.some((n) => /_2$/.test(n)) && out.includes('<form')) && Object.entries(ready).every(([k, [, names, out]]) => ['Quick opinion', 'Customer survey', 'Rating with stars', 'Survey for the team', 'Opinion on this site'].includes(k) || (names.includes('name') && names.includes('privacy') && out.includes('autocomplete="name"'))), JSON.stringify(Object.entries(ready).map(([k, v]) => [k, v[1]])));
php(`foreach([${Object.values(ready).map(([i]) => i).join()}] as $i)wp_delete_post($i,true);return 1;`);
check('editor opens', (await admin.open(`/wp-admin/post.php?post=${id}&action=edit`)).text.includes('openplug-forms/assets/editor.js'));
await start({ admin, guest, mails, reset });
await security({ admin, guest, mails, reset });
await visitors({ admin, guest, mails, reset });
await browser({ mails, reset });
await editor({ admin, mails, reset });
await easy({ admin, guest, mails, reset });
await care({ admin, guest, mails, reset });
await imports({ mails, reset });
const left = uninstall('openplug-forms');
check('nothing left', left.length === 0 && !existsSync(`${path}/wp-content/uploads/openplug-forms`) && php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type LIKE 'openplug%'");`) === 0, left);
finish('forms');
