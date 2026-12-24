// What people and their sites go through: old copies of a page, no JavaScript, mistakes, double clicks, broken email, many entries.
// Called by test.mjs, on the same throwaway WordPress.
import { Browser, check, form, php, url } from './lib.mjs';

const text = (s) => `base64_decode('${Buffer.from(s).toString('base64')}')`;
const field = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
const make = (title, content, settings = `['to'=>'a@example.test']`) => php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'${title}','post_content'=>${text(Array.isArray(content) ? content.map(field).join('\n') : content)}]));update_post_meta($i,'openplug_form_settings',${settings});return $i;`);
const page = (content) => php(`return str_replace(home_url(),'',get_permalink(wp_insert_post(['post_type'=>'page','post_title'=>'Page','post_status'=>'publish','post_content'=>wp_slash(${text(content)})])));`);
const entries = (id, status = 'publish') => php(`return array_map(function($p){return \\OpenPlug\\Forms\\entry_rows($p->ID);},get_posts(['post_type'=>'openplug_entry','post_status'=>'${status}','post_parent'=>${id},'numberposts'=>-1]));`);
const action = (html) => html.match(/<form class="openplug-form"[^>]* action="([^"]+)"/)[1];
const ENDPOINT = '/wp-json/openplug-forms/v1/submit';

export async function visitors({ admin, guest, mails, reset }) {
  const post = async (fields, headers = {}) => { const r = await guest.post(ENDPOINT, fields, { headers: { accept: 'application/json', ...headers } }); try { return JSON.parse(r.text); } catch { return { text: r.text }; } };
  // As a browser without JavaScript would do.
  const send = async (from, changes = {}, headers = {}) => {
    const { text: html } = await guest.open(from);
    const fields = form(html, 'openplug-form__submit').filter(([k]) => !(k in changes)).concat(Object.entries(changes).filter(([, v]) => v !== null).flatMap(([k, v]) => [].concat(v).map((x) => [k, x])));
    return guest.post(action(html), fields, { headers: { accept: 'text/html,application/xhtml+xml', referer: url + from, ...headers } });
  };
  reset();
  mails();

  // One form in two places of a page.
  const contact = make('Twice', [
    { type: 'text', label: 'Name', name: 'name', required: true }, { type: 'email', label: 'Email', name: 'email', required: true }, { type: 'textarea', label: 'Message', name: 'message' },
    { type: 'select', label: 'Size', name: 'size', options: '10x15\n20x30 -- large\nIt\'s "big"...' }, { type: 'checkboxes', label: 'Extras', name: 'extras', options: 'Frame\nGlass' },
    { type: 'radio', label: 'Paper', name: 'paper', options: 'Matt\nGloss', value: 'Matt' }, { type: 'checkbox', label: 'Privacy', name: 'privacy', required: true },
  ], `['to'=>'a@example.test','success'=>'Thanks a lot!']`);
  const block = `<!-- wp:openplug/form {"id":${contact}} /-->`;
  const twice = page(block + block);
  let html = (await guest.open(twice)).text;
  const ids = [...html.split('<main')[1].matchAll(/\sid="(opform-[^"]+)"/g)].map((m) => m[1]);
  check('two copies of a form do not share IDs', ids.length > 10 && new Set(ids).size === ids.length, ids);
  check('and each label leads to its own field', [...html.matchAll(/<label for="(opform-[^"]+)"/g)].map((m) => m[1]).every((x, i, all) => ids.includes(x) && all.indexOf(x) === i));

  // Texts that WordPress makes nicer on the page: 10x15 becomes 10×15.
  const one = page(block);
  html = (await guest.open(one)).text;
  const choices = form(html, 'openplug-form__submit') && [...html.matchAll(/<option value="([^"]*)"/g)].map((m) => m[1]);
  check('choices are sent as they were written', choices.includes('10x15') && choices.includes('20x30 -- large'), choices);

  // A mistake, without JavaScript.
  const typed = { 'fields[name]': 'Anna "A" <b>', 'fields[email]': 'anna@', 'fields[message]': 'First line\nSecond, à la carte', 'fields[size]': '10x15', 'fields[extras][]': ['Glass'], 'fields[paper]': 'Gloss' };
  let r = await send(one, typed);
  check('a mistake leads back to the page', r.status === 303 && r.to.startsWith(url + one) && !/anna|carte/i.test(r.to), `${r.status} ${r.to}`);
  let back = await guest.open(r.to.split('#')[0]);
  let kept = Object.fromEntries(form(back.text, 'openplug-form__submit'));
  check('what was typed is still there', kept['fields[name]'] === 'Anna "A" <b>' && kept['fields[email]'] === 'anna@' && kept['fields[message]'] === 'First line\nSecond, à la carte' && kept['fields[size]'] === '10x15' && kept['fields[extras][]'] === 'Glass' && kept['fields[paper]'] === 'Gloss' && !back.text.includes('Anna "A" <b>'), JSON.stringify(kept));
  const box = (name) => back.text.split(`data-field="${name}"`)[1]?.split('data-field=')[0] ?? '';
  check('each mistake is told next to its field', /aria-invalid="true"/.test(box('email')) && box('email').includes('does not look like an email') && /aria-invalid="true"/.test(box('privacy')) && !/aria-invalid/.test(box('name')) && back.text.includes('Check the marked fields.'));
  check('the page with those answers is not kept by caches', /no-store|no-cache|private/.test(back.headers.get('cache-control') ?? ''), back.headers.get('cache-control'));
  back = await guest.open(r.to.split('#')[0]);
  check('and they are given back only once', !back.text.includes('Second, à la carte') && back.text.includes('openplug-form__submit'));
  r = await send(one, { ...typed, 'fields[email]': 'anna@example.test', 'fields[privacy]': '1' });
  check('then it is sent', r.status === 303 && r.to.includes('opform_sent=1') && (await guest.open(r.to.split('#')[0])).text.includes('Thanks a lot!') && entries(contact)[0]?.size.value === '10x15', r.to);
  r = await send(one, { 'fields[name]': 'No referrer', 'fields[email]': 'b@example.test', 'fields[privacy]': '1' }, { referer: '' });
  check('back to the right page also when the browser does not say which', r.to.startsWith(url + one), r.to);

  // The same message twice.
  reset();
  mails();
  const mine = { 'fields[name]': 'Double', 'fields[email]': 'double@example.test', 'fields[privacy]': '1' };
  const both = await Promise.all([send(one, mine), send(one, mine)]);
  check('a double click sends one message, and says so', both.every((x) => x.to.includes('opform_sent=1')) && entries(contact).filter((e) => e.name.value === 'Double').length === 1 && mails().length === 1, both.map((x) => x.to));
  const vote = { form: contact, seconds: '9', 'fields[name]': 'Vote', 'fields[email]': 'v@example.test', 'fields[privacy]': '1' };
  const votes = [await post({ ...vote, once: 'aaaaaaaaaaaaaaaa' }), await post({ ...vote, once: 'aaaaaaaaaaaaaaaa' }), await post({ ...vote, once: 'bbbbbbbbbbbbbbbb' })];
  check('two people can write the same thing', votes.every((x) => x.ok) && entries(contact).filter((e) => e.name.value === 'Vote').length === 2, JSON.stringify(votes));
  reset();

  // Mistakes are not messages.
  for (let i = 0; i < 12; i++) await post({ ...vote, 'fields[email]': 'no', once: `mistake${i}aaaaaaaa` });
  let a = await post({ ...vote, 'fields[name]': 'Patient', once: 'cccccccccccccccc' });
  check('who makes mistakes can still send', a.ok === true, JSON.stringify(a));
  php(`update_option('openplug_forms',['limit'=>1]+(array)get_option('openplug_forms'));return 1;`);
  r = await send(one, { ...mine, 'fields[name]': 'Too many' });
  check('says it when there are too many messages', r.to.includes('opform_sent=0') && (await guest.open(r.to.split('#')[0])).text.includes('Too many messages'), r.to);
  php(`update_option('openplug_forms',['limit'=>10]+(array)get_option('openplug_forms'));return 1;`);
  reset();

  // The server throws away a request that is too large, with everything in it: only the address is left.
  r = await guest.open(action(html), { method: 'POST', headers: { accept: 'application/json', 'content-type': 'application/x-www-form-urlencoded' }, body: '' });
  check('a request too large gets an answer', JSON.parse(r.text).ok === false && Boolean(JSON.parse(r.text).message), r.text);

  // The form has changed, but a cache still shows the page as it was.
  const before = Object.fromEntries(form(html, 'openplug-form__submit'));
  php(`$c=str_replace(['"label":"Message","name":"message"','"name":"size"'],['"label":"Your story","name":"story","required":true','"name":"format"'],get_post(${contact})->post_content);wp_update_post(wp_slash(['ID'=>${contact},'post_content'=>$c]));return 1;`);
  mails();
  a = await post({ ...before, seconds: '9', 'fields[name]': 'From the cache', 'fields[email]': 'old@example.test', 'fields[message]': 'My\nstory', 'fields[size]': '10x15', 'fields[privacy]': '1' });
  let last = entries(contact).find((e) => e.name.value === 'From the cache');
  check('an old copy of the page still works', a.ok === true && last?.message?.value === 'My\nstory' && last.size?.value === '10x15' && mails()[0]?.message.includes('My\nstory'), JSON.stringify([a, last]));
  a = await post({ ...before, seconds: '9', 'fields[name]': 'From the cache', 'fields[email]': 'old@example.test' });
  check('but consent is never skipped', a.ok === false && a.errors.privacy, JSON.stringify(a));
  const fresh = Object.fromEntries(form((await guest.open(one)).text, 'openplug-form__submit'));
  a = await post({ ...fresh, 'fields[name]': 'New', 'fields[email]': 'n@example.test', 'fields[privacy]': '1', 'fields[story]': '', 'fields[other]': 'x' });
  check('and the current page has no such freedom', a.ok === false && a.errors.story, JSON.stringify(a));
  php(`wp_update_post(wp_slash(['ID'=>${contact},'post_content'=>str_replace(['Frame','Gloss'],['Wood','Satin'],get_post(${contact})->post_content)]));return 1;`);
  a = await post({ ...fresh, seconds: '9', 'fields[name]': 'Old choices', 'fields[email]': 'n@example.test', 'fields[privacy]': '1', 'fields[story]': 'x', 'fields[extras][]': 'Frame', 'fields[paper]': 'Gloss' });
  last = entries(contact).find((e) => e.name.value === 'Old choices');
  check('choices taken away are still received from an old copy', a.ok === true && last?.extras?.value === 'Frame' && last.paper.value === 'Gloss', JSON.stringify([a, last]));
  reset();

  // Fields that come from a synced pattern, and blocks hidden in the editor.
  const synced = php(`return wp_insert_post(['post_type'=>'wp_block','post_status'=>'publish','post_title'=>'Shared','post_content'=>wp_slash(${text(`<!-- wp:group --><div class="wp-block-group">${field({ type: 'text', label: 'Town', name: 'town' })}</div><!-- /wp:group -->`)})]);`);
  const shared = make('Shared', `${field({ type: 'text', label: 'Name', name: 'name' })}<!-- wp:block {"ref":${synced}} /-->${field({ type: 'text', label: 'Hidden', name: 'gone', required: true, metadata: { blockVisibility: false } })}`);
  html = php(`return do_shortcode('[opforms id="${shared}"]');`);
  a = await post({ form: shared, seconds: '9', 'fields[name]': 'Ugo', 'fields[town]': 'Verona' });
  last = entries(shared)[0];
  check('fields of a synced pattern are received', html.includes('fields[town]') && last?.town?.value === 'Verona' && last.town.label === 'Town', JSON.stringify([a, last]));
  check('a field hidden in the editor is not asked for', html.includes('fields[gone]') === Boolean(a.errors?.gone), JSON.stringify(a));

  // Blocks written by hand or by a program.
  const odd = make('Odd', [{ type: 'number', label: 'Age', name: 'age', min: 18 }, { type: 'select', label: 'Pick', name: 'pick', options: ['a'] }, { type: 'text', label: 'Phone Number', name: 'Phone Number' }, { type: 'text', label: 'Hour', name: 'hour', required: true, showIf: 'Phone Number' }]);
  a = await post({ form: odd, seconds: '9', 'fields[age]': '30' });
  check('attributes of the wrong kind do not break the form', a.ok === true, JSON.stringify(a).slice(0, 300));
  html = php(`return do_shortcode('[opforms id="${odd}"]');`);
  check('a rule finds a field whose name has spaces', html.includes('data-if="phone_number"') && (await post({ form: odd, seconds: '9', 'fields[phone_number]': '1' })).errors?.hour, html.slice(0, 200));

  // Email.
  reset();
  mails();
  const asks = make('Asks', [{ type: 'text', label: 'Name', name: 'name' }, { type: 'email', label: 'Email', name: 'email' }, { type: 'text', label: 'Phone', name: 'phone', showIf: 'name', showIs: 'x' }, { type: 'file', label: 'File', name: 'file' }], `['to'=>'a@example.test','subject'=>'{name}, {phone}{file}!','reply'=>true,'reply_message'=>'Hi {name} {phone}. {all}']`);
  await post({ form: asks, seconds: '9', 'fields[name]': 'Ida', 'fields[email]': 'ida@example.test' });
  let sent = mails();
  check('no words in braces for what was not asked', sent[0]?.subject === 'Ida, !' && !/[{}]/.test(sent[1]?.message), JSON.stringify(sent.map((m) => [m.subject, m.message])));
  const zip = new FormData();
  for (const [k, v] of Object.entries({ form: asks, seconds: '9', 'fields[name]': 'Eve', 'fields[email]': 'eve@example.test' })) zip.append(k, String(v));
  zip.append('fields[file]', new File([Buffer.from('504b0506000000000000000000000000000000000000', 'hex')], 'www.free-money.zip'));
  await guest.post(ENDPOINT, zip, { headers: { accept: 'application/json' } });
  sent = mails();
  check('the name of a file is not a link in the answer', sent.length === 2 && sent[1].message.includes('free-money') && !/\w\.zip/.test(sent[1].message), JSON.stringify(sent.map((m) => m.message)));
  const state = () => php(`$p=get_posts(['post_type'=>'openplug_entry','post_parent'=>${asks},'numberposts'=>1,'orderby'=>'ID'])[0];return [\\OpenPlug\\Forms\\entry_rows($p->ID)['name']['value'],(string)get_post_meta($p->ID,'_openplug_mail_problem',true)];`);
  php(`update_option('t_fail','throw');return 1;`);
  a = await post({ form: asks, seconds: '9', 'fields[name]': 'Thrown', 'fields[email]': 'ida@example.test' });
  let s = state();
  check('an email plugin that breaks does not lose the message', a.ok === true && s[0] === 'Thrown' && s[1].includes('broken'), JSON.stringify([a, s]));
  php(`update_option('t_fail','die');return 1;`);
  await post({ form: asks, seconds: '9', 'fields[name]': 'Killed', 'fields[email]': 'ida@example.test' });
  s = state();
  check('nor one that stops everything, and the entry says it', s[0] === 'Killed' && s[1] !== '', JSON.stringify(s));
  php(`update_option('t_fail',1);$s=\\OpenPlug\\Forms\\form_settings(${asks});$s['store']=false;update_post_meta(${asks},'openplug_form_settings',$s);return 1;`);
  const again = { form: asks, seconds: '9', 'fields[name]': 'Again', 'fields[email]': 'ida@example.test', once: 'dddddddddddddddd' };
  a = [await post(again)];
  php(`delete_option('t_fail');return 1;`);
  mails();
  a.push(await post(again));
  check('a message that did not leave can be sent again', a[0].ok === false && a[1].ok === true && mails().some((m) => m.subject.startsWith('Again')), JSON.stringify(a));
  reset();

  // Some sites close the REST API to visitors.
  php(`file_put_contents(WPMU_PLUGIN_DIR.'/c.php','<?php add_filter("rest_authentication_errors",function($r){return is_user_logged_in()?$r:new WP_Error("closed","Closed",["status"=>401]);});');return 1;`);
  a = await post({ form: asks, seconds: '9', 'fields[name]': 'Closed', 'fields[email]': 'ida@example.test' });
  check('forms work also where the REST API is closed', a.ok === true && (await guest.open('/wp-json/wp/v2/posts')).status === 401, JSON.stringify(a));
  php(`unlink(WPMU_PLUGIN_DIR.'/c.php');return 1;`);
  reset();

  // The visitor reads the language of the page, the people of the site their own.
  php(`file_put_contents(WPMU_PLUGIN_DIR.'/l.php','<?php add_filter("get_available_languages",function($l){$l[]="it_IT";return $l;});add_filter("gettext_openplug-forms",function($t){return "it_IT"===determine_locale()?"IT ".$t:$t;});add_filter("locale",function($l){return isset($_GET["inlang"])?"it_IT":$l;});');return 1;`);
  html = (await guest.open(`${one}?inlang=1`)).text;
  const italian = Object.fromEntries(form(html, 'openplug-form__submit'));
  a = await post({ ...italian, 'fields[email]': 'no' });
  check('mistakes in the language of the page', a.errors?.email?.startsWith('IT '), JSON.stringify(a));
  mails();
  await post({ ...italian, seconds: '9', 'fields[name]': 'Lia', 'fields[email]': 'lia@example.test', 'fields[privacy]': '1', 'fields[story]': 'x' });
  sent = mails();
  check('the notification in the one of the site', sent[0]?.subject.startsWith('New message'), sent[0]?.subject);
  php(`unlink(WPMU_PLUGIN_DIR.'/l.php');return 1;`);
  reset();

  // Many entries.
  const many = php(`global $wpdb;$r=['a'=>['label'=>'Vote','type'=>'radio','value'=>"Yes, it's",'file'=>'']];for($i=0;$i<150;$i++)\\OpenPlug\\Forms\\store_entry(${shared},$r,'');$q=$wpdb->num_queries;$id=\\OpenPlug\\Forms\\store_entry(${shared},$r,'');return [$wpdb->num_queries-$q,$id];`);
  check('a new entry costs the same when there are many', many[0] < 40, many[0]);
  const LIST = '/wp-admin/admin.php?page=openplug-forms&tab=messages';
  html = (await admin.open(`${LIST}&form=${shared}`)).text;
  const csv = (await admin.open(html.match(/href="([^"]*openplug_forms_export[^"]*)"/)[1])).text;
  check('all of them are in the export', csv.trim().split('\n').length === 153 && csv.includes('Verona') && csv.startsWith('\uFEFFDate,Form'), csv.trim().split('\n').length);
  check('search finds words with an apostrophe', (await admin.open(`${LIST}&form=${shared}&s=${encodeURIComponent("it's")}`)).text.includes('>151 items<'));

  // An old message marked as spam is not deleted the same day.
  const old = php(`$i=\\OpenPlug\\Forms\\store_entry(${shared},['a'=>['label'=>'A','type'=>'text','value'=>'Old one','file'=>'']],'');$t=gmdate('Y-m-d H:i:s',time()-60*DAY_IN_SECONDS);$GLOBALS['wpdb']->update($GLOBALS['wpdb']->posts,['post_date'=>$t,'post_date_gmt'=>$t],['ID'=>$i]);clean_post_cache($i);return $i;`);
  html = (await admin.open(`${LIST}&form=${shared}&s=Old+one`)).text;
  const mark = (page, what) => page.match(new RegExp(`href="([^"]*action=${what}&[^"]*item=${old}&[^"]*)"`))?.[1];
  await admin.open(mark(html, 'spam'));
  php(`do_action('openplug_forms_daily');return 1;`);
  check('a message marked as spam waits its 30 days', php(`return get_post_status(${old});`) === 'openplug_spam');
  php(`update_option('t_fail',1);return 1;`);
  html = (await admin.open(`${LIST}&status=spam`)).text;
  html = (await admin.follow(await admin.open(mark(html, 'ham')))).text;
  check('does not say that an email left when it did not', html.includes('1 message taken out of Spam') && !html.includes('sent to you by email') && html.includes('its email could not be sent'), html.match(/<div[^>]*notice[^>]*>[\s\S]{0,300}/)?.[0]);
  php(`delete_option('t_fail');wp_delete_post(${old},true);return 1;`);

  // The daily cleaning, on a site where the plugin was never activated by hand.
  php(`wp_clear_scheduled_hook('openplug_forms_daily');return 1;`);
  await guest.open('/');
  check('the daily cleaning comes back by itself', php(`return (bool)wp_next_scheduled('openplug_forms_daily');`));

  // Someone who writes pages, but may not touch those of others.
  php(`add_role('pages_only','Pages',['read'=>true,'edit_pages'=>true,'publish_pages'=>true,'edit_published_pages'=>true]);wp_insert_user(['user_login'=>'pager','user_pass'=>'admin','role'=>'pages_only','user_email'=>'p@example.test']);return 1;`);
  const pager = new Browser();
  await pager.login('pager', 'admin');
  html = (await pager.open(LIST)).text;
  check('messages closed to who may not edit the pages of others', (await pager.open('/wp-admin/edit.php?post_type=page')).status === 200 && !/Verona|Vote|Yes, it/.test(html));
  php(`remove_role('pages_only');wp_delete_user(username_exists('pager'));return 1;`);
  check('no preview of an entry for other sites', !/Killed|Verona|Yes/.test((await guest.open(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(`${url}/?p=${many[1]}`)}`)).text));

  // A form that is not there any more.
  php(`wp_delete_post(${shared},true);return 1;`);
  html = (await admin.open(LIST)).text;
  check('entries of a deleted form stay, and say it', html.includes('Deleted form'));
  reset();
}
