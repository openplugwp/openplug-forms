// The first form, the preview, the test, and the right person for each message. Called by test.mjs, on the same throwaway WordPress.
import { Browser, check, form, php, url } from './lib.mjs';

const PAGE = '/wp-admin/admin.php?page=openplug-forms';
const clean = (html) => !/critical error|<b>(Warning|Fatal|Notice|Deprecated)/.test(html);
const block = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
const make = (title, fields, settings) => php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'${title}','post_content'=>base64_decode('${Buffer.from(fields.map(block).join('\n')).toString('base64')}')]));update_post_meta($i,'openplug_form_settings',json_decode(base64_decode('${Buffer.from(JSON.stringify(settings)).toString('base64')}'),true));return $i;`);

export async function start({ admin, guest, mails, reset }) {
  reset(); mails();

  // Old addresses.
  for (const [from, to] of [
    ['edit.php?post_type=openplug_form', 'tab=forms'], ['edit.php?post_type=openplug_entry&post_status=openplug_spam&s=anna', 'tab=messages&status=spam&s=anna'],
    ['post-new.php?post_type=openplug_form', 'tab=forms&new=1'], ['edit.php?post_type=openplug_form&page=openplug-forms', 'tab=settings'],
  ]) {
    const r = await admin.open(`/wp-admin/${from}`);
    check(`${from} leads to the new page`, r.status === 302 && r.to.includes(`admin.php?page=openplug-forms&${to}`), r.to ?? r.status);
  }

  // Choosing.
  let html = (await admin.open(`${PAGE}&tab=forms&new=1`)).text;
  const slugs = [...html.matchAll(/class="openplug-choice" href="[^"]*new=([a-z]+)"/g)].map((m) => m[1]);
  check('the ready forms are shown by picture', slugs.length === 41 && (html.match(/class="opforms-picture"/g) ?? []).length === 41 && clean(html), slugs.length);
  let bad = '';
  for (const slug of slugs) {
    const [step, look] = await Promise.all([admin.open(`${PAGE}&tab=forms&new=${slug}`), admin.open(`/?openplug_forms_preview=${slug}`)]);
    if (!step.text.includes('Who gets the messages?') || !clean(step.text) || !look.text.includes('class="openplug-form"') || !clean(look.text)) bad += ` ${slug}`;
  }
  check('each of them can be chosen, and seen', bad === '', bad);

  // Who and where.
  const answer = async (slug, changes) => {
    const page = (await admin.open(`${PAGE}&tab=forms&new=${slug}`)).text;
    const fields = form(page, 'name="ready"').filter(([k]) => !(k in changes)).concat(Object.entries(changes));
    return admin.post(`${PAGE}&tab=forms&new=${slug}`, fields);
  };
  const forms = () => php(`return array_map('intval',get_posts(['post_type'=>'openplug_form','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']));`);
  const before = forms();
  let r = await answer('repair', { 'openplug_new[to]': 'not an address', 'openplug_new[title]': 'Ask us <b>now</b>' });
  check('a wrong address is told, and what was typed stays', r.status === 200 && r.text.includes('role="alert"') && r.text.includes('value="not an address"') && r.text.includes('value="Ask us now"') && forms().length === before.length);
  r = await answer('repair', { 'openplug_new[to]': 'a@example.test, b@' });
  check('so is one of two', r.text.includes('role="alert"') && forms().length === before.length);
  r = await answer('repair', { 'openplug_new[to]': 'workshop@example.test; office@example.test', 'openplug_new[place]': 'new', 'openplug_new[title]': 'Repairs' });
  const id = forms().find((i) => !before.includes(i));
  check('the form is made', r.status === 302 && r.to.includes(`preview=${id}`), r.to ?? r.status);
  html = (await admin.follow(r)).text;
  check('and says where it is', html.includes('Your form is on the new page “Repairs”') && html.includes('You find it on:') && html.includes(`[opforms id=&quot;${id}&quot;]`) && clean(html));
  const page = php(`$p=get_posts(['post_type'=>'page','title'=>'Repairs','post_status'=>'any'])[0];return [$p->ID,$p->post_status,get_permalink($p),get_post_meta(${id},'openplug_form_settings',true)];`);
  check('with who gets the messages and the words after it', page[1] === 'publish' && page[3].to === 'workshop@example.test, office@example.test' && page[3].success.startsWith('Thank you'), JSON.stringify(page));
  check('visitors see it at once', (await guest.open(page[2])).text.includes(`name="form" value="${id}"`));
  // On pages that are already there.
  const [blocks, classic, built] = php(`return [wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'With blocks','post_content'=>'<!-- wp:paragraph --><p>A \\\\\\\\ b</p><!-- /wp:paragraph -->']),wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Classic','post_content'=>'<p>Old</p>']),wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Built','post_content'=>'x','meta_input'=>['_elementor_edit_mode'=>'builder']])];`);
  const place = async (to) => {
    const text = (await admin.open(`${PAGE}&tab=forms&preview=${id}`)).text;
    return (await admin.follow(await admin.post(`${PAGE}&tab=forms`, form(text, 'name="page_id"').filter(([k]) => k !== 'page_id').concat([['page_id', to]])))).text;
  };
  const content = (p) => php(`return get_post(${p})->post_content;`);
  await place(blocks);
  check('added at the end of a page, which stays as it was', content(blocks).startsWith('<!-- wp:paragraph --><p>A \\ b</p>') && content(blocks).endsWith(`<!-- wp:openplug/form {"id":${id}} /-->`), content(blocks));
  await place(classic);
  check('a shortcode where there are no blocks', content(classic) === `<p>Old</p>\n\n[opforms id="${id}"]`, content(classic));
  html = await place(built);
  check('a page builder keeps its page, and we say what to do', content(built) === 'x' && html.includes('made with a page builder'), content(built));
  html = (await admin.open(`${PAGE}&tab=forms`)).text;
  check('the list says where each form is', html.includes('With blocks') && html.includes('Classic') && html.includes('workshop@example.test, office@example.test') && clean(html));

  // The preview.
  const look = await admin.open(`/?openplug_forms_preview=${id}`);
  check('the preview is only for who edits the form', look.text.includes('What is broken?') && look.headers.get('x-robots-tag') === 'noindex' && (await guest.open(`/?openplug_forms_preview=${id}`)).status === 403 && (await guest.open('/?openplug_forms_preview=contact')).status === 403, `${look.status} ${look.headers.get('x-robots-tag')} ${look.text.slice(-600)}`);
  const words = Buffer.from(block({ type: 'text', label: 'Unsaved words' })).toString();
  check('what is not saved is shown only with its key', (await admin.post(`/?openplug_forms_preview=${id}`, { content: words })).status === 403);
  const key = (await admin.open(`/wp-admin/post.php?post=${id}&action=edit`)).text.match(/"nonce":"([a-z0-9]+)","types"/)?.[1] ?? (await admin.open(`/wp-admin/post.php?post=${id}&action=edit`)).text.match(/openplugForms = .*?"nonce":"([a-z0-9]+)"/)?.[1];
  check('and then it is', (await admin.post(`/?openplug_forms_preview=${id}`, { content: words, _wpnonce: key })).text.includes('Unsaved words'), `${key} ${(await admin.post(`/?openplug_forms_preview=${id}`, { content: words, _wpnonce: key })).text.slice(-500)}`);

  // A test.
  mails();
  const test = async (which, changes = []) => {
    const text = (await admin.open(`${PAGE}&tab=forms&preview=${which}`)).text;
    return (await admin.follow(await admin.post(`${PAGE}&tab=forms`, form(text, 'value="test"').filter(([k]) => !changes.some(([c]) => c === k)).concat(changes)))).text;
  };
  const kept = () => php(`return array_sum((array)wp_count_posts('openplug_entry'));`);
  const had = kept();
  html = await test(id);
  let sent = mails();
  check('a test really leaves', sent.length === 1 && sent[0].to.join() === 'workshop@example.test,office@example.test' && sent[0].subject.startsWith('[Test] ') && sent[0].message.startsWith('This is a test.'), JSON.stringify(sent));
  check('and shows the email that arrived', html.includes('Test sent') && html.includes('Sent to workshop@example.test, office@example.test') && /<iframe class="opforms-mail" sandbox="allow-same-origin"[^>]*srcdoc="/.test(html) && clean(html), html.match(/id="opforms-result"[\s\S]{0,500}/)?.[0]);
  check('nothing of it is kept', kept() === had);
  php(`update_option('t_fail',1);return 1;`);
  html = await test(id);
  check('it says when the email does not leave, and what to do', html.includes('The test did not work') && html.includes('The email did not leave the site') && html.includes('Many web servers are not good at sending email'));
  php(`delete_option('t_fail');return 1;`);
  check('others cannot make one', (await guest.post('/wp-json/openplug-forms/v1/test', { form: id })).status === 401 && mails().length === 0);

  // The right person, the right answer.
  const rules = make('Rules by answer', [
    { type: 'text', label: 'Name', name: 'name' }, { type: 'email', label: 'Email', name: 'email' },
    { type: 'select', label: 'Subject', name: 'subject', options: 'Information\nRepairs & <parts>\n< 50 €' },
    { type: 'checkboxes', label: 'More', name: 'more', options: 'Van\nInvoice' },
  ], {
    to: 'office@example.test', success: 'Usual words', redirect: `${url}/thanks`, reply: true, reply_message: 'Hello {name}, see https://owner.example/ {all}',
    rules: [{ field: 'subject', is: 'Repairs & <parts>', to: 'workshop@example.test', success: 'The "workshop" & co call you' }, { field: 'more', is: 'Invoice', to: 'invoices@example.test, office@example.test', success: '' }, { field: 'subject', is: '', to: 'nobody@example.test', success: '' }],
  });
  const post = async (fields, headers = { accept: 'application/json' }) => {
    reset();
    const answered = await guest.post('/wp-json/openplug-forms/v1/submit', { form: rules, seconds: '9', 'fields[name]': 'Anna', 'fields[email]': 'visitor@example.test', ...fields }, { headers });
    try { return JSON.parse(answered.text); } catch { return answered; }
  };
  let a = await post({ 'fields[subject]': 'Information' });
  sent = mails();
  check('without a rule, the usual people', a.ok && a.message === 'Usual words' && a.redirect?.endsWith('/thanks') && sent[0].to.join() === 'office@example.test', JSON.stringify([a, sent[0]]));
  a = await post({ 'fields[subject]': 'Repairs & <parts>' });
  sent = mails();
  check('a rule: another person, other words, no other page', a.ok && a.message === 'The "workshop" & co call you' && !a.redirect && sent[0].to.join() === 'workshop@example.test', JSON.stringify([a, sent[0]?.to]));
  check('the chosen address is written in the message', php(`return get_post_meta(get_posts(['post_type'=>'openplug_entry','post_parent'=>${rules},'numberposts'=>1,'orderby'=>'ID'])[0]->ID,'_openplug_to',true);`) === 'workshop@example.test');
  a = await post({ 'fields[subject]': 'Repairs & <parts>', 'fields[more][]': 'Invoice' });
  check('two rules: both, each once', mails()[0].to.join() === 'workshop@example.test,invoices@example.test,office@example.test');
  a = await post({ 'fields[subject]': '< 50 €' });
  check('a choice with a sign of HTML is accepted', a.ok && mails()[0].message.includes('< 50 €'), JSON.stringify(a));
  a = await post({ 'fields[subject]': 'Information', to: 'evil@example.test', 'settings[to]': 'evil@example.test', 'rules[0][to]': 'evil@example.test', 'fields[to]': 'evil@example.test', 'fields[name]': 'x\r\nBcc: evil@example.test' });
  sent = mails();
  check('nobody can add an address from outside', !JSON.stringify([sent.map((m) => m.to), sent.map((m) => m.headers), sent.map((m) => m.subject)]).includes('evil@example.test,') && sent[0].to.join() === 'office@example.test' && sent[0].headers.join() === 'Reply-To: visitor@example.test' && !/[\r\n]/.test(sent[0].subject), JSON.stringify(sent.map((m) => [m.to, m.headers])));
  r = await post({ 'fields[subject]': 'Repairs & <parts>' }, { accept: 'text/html', referer: page[2] });
  check('the rule works without JavaScript too', r.status === 303 && r.to.includes('opform_rule=0'), r.to);
  const shown = php(`$_GET=['opform'=>'${rules}','opform_sent'=>'1','opform_rule'=>'0'];$h=do_shortcode('[opforms id="${rules}"]');$_GET['opform_rule']='99';return [$h,do_shortcode('[opforms id="${rules}"]')];`);
  check('with its words, as plain text', shown[0].includes('The &quot;workshop&quot; &amp; co call you') && shown[1].includes('Usual words'), shown[0].slice(0, 300));

  // What visitors write, in the tidy email and in the dashboard.
  const nasty = '<img src=x onerror=alert(1)>"\'><script>alert(2)</script>{email} https://evil.example/';
  await post({ 'fields[subject]': 'Information', 'fields[name]': nasty });
  sent = mails();
  check('nothing that runs in the emails', !/<img src=x|<script/i.test(sent[0].html + sent[1].html) && !sent[0].html.includes('href="https://evil.example') && !/href="[^"]*evil/.test(sent[1].html) && sent[1].html.includes('href="https://owner.example/"'), sent[1]?.html);
  check('words in braces written by a visitor stay words', !sent[1].message.includes('Hello visitor@example.test'));
  const list = (await admin.open(`${PAGE}&tab=messages&form=${rules}`)).text;
  const newest = php(`return get_posts(['post_type'=>'openplug_entry','post_parent'=>${rules},'numberposts'=>1,'orderby'=>'ID'])[0]->ID;`);
  const one = (await admin.open(`${PAGE}&tab=messages&view=${newest}`)).text;
  check('nor in the dashboard', !/<img src=x|<script>alert/.test(list + one) && clean(list + one));

  // As it leaves for real, written by the library of WordPress: both ways in one message, and the next email as it was.
  const real = php(`remove_all_filters('pre_wp_mail');global $seen;$seen=[];add_action('phpmailer_init',function($m){global $seen;$m->preSend();$seen[]=[$m->getSentMIMEMessage(),$m->AltBody];throw new Exception('Enough');},99);$p=\\OpenPlug\\Forms\\send_mail(['to'=>'a@example.test','subject'=>'S','message'=>'Plain words','headers'=>['Reply-To: v@example.test'],'attachments'=>[],'html'=>'<p>Tidy words</p>']);try{wp_mail('a@example.test','Other','Of another plugin');}catch(Exception $e){}return [$seen,$p];`);
  check('the email has both ways in it', /multipart\/alternative/.test(real[0][0][0]) && real[0][0][0].includes('Plain words') && real[0][0][0].includes('<p>Tidy words</p>') && real[0][0][0].includes('Reply-To: v@example.test'), real[0][0]?.[0]);
  check('and leaves nothing to the next one', real[0][1][1] === '' && !real[0][1][0].includes('Plain words') && !/multipart/.test(real[0][1][0]), real[0][1]?.[0]);

  // Letters off, and a plugin of others that changes the text.
  php(`update_option('openplug_forms',['tidy'=>0]+(array)get_option('openplug_forms',[]));return 1;`);
  await post({ 'fields[subject]': 'Information' });
  check('only plain text if one prefers', !mails().some((m) => m.html));
  php(`delete_option('openplug_forms');file_put_contents(WPMU_PLUGIN_DIR.'/f.php','<?php add_filter("openplug_forms_mail",function($m){$m["message"].="\\nAdded";return $m;});');return 1;`);
  await post({ 'fields[subject]': 'Information' });
  sent = mails();
  check('a filter on the text still decides what leaves', sent[0].message.endsWith('Added') && !sent[0].html);
  php(`unlink(WPMU_PLUGIN_DIR.'/f.php');return 1;`);

  // A test of one rule, and forms that cannot work.
  html = await test(rules, [['rule', '0']]);
  sent = mails();
  check('a test of one answer goes where that answer goes', sent[0].to.join() === 'workshop@example.test' && sent[1]?.to.startsWith('admin@') && html.includes('The &quot;workshop&quot; &amp; co call you') && html.includes('The automatic answer, for the visitor'), JSON.stringify(sent.map((m) => m.to)));
  const broken = make('Broken', [{ type: 'select', label: 'Size', name: 'size', required: true }], { to: 'office@example.test', rules: [{ field: 'size', is: 'XL', to: 'x@example.test' }] });
  html = await test(broken);
  check('a form nobody can send says it', html.includes('has no choices') && html.includes('“XL”') && mails().length === 0);
  const now = php(`return \\OpenPlug\\Forms\\form_problems(${broken});`);
  check('with each thing to fix', now.length === 2, JSON.stringify(now));
  php(`wp_delete_post(${broken},true);return 1;`);

  // How things are.
  const read = `foreach(get_posts(['post_type'=>'openplug_entry','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $i)delete_post_meta($i,'_openplug_new');`;
  const state = () => php(`require_once WP_PLUGIN_DIR.'/openplug-forms/includes/admin.php';$o=\\OpenPlug\\Forms\\overview();$w=apply_filters('openplug_weekly',[]);return [$o['state'],$o['title'],$w['openplug-forms']['lines'],\\OpenPlug\\Forms\\health_test()['status']];`);
  // The rule without an answer is one of the things to fix.
  php(`${read}$s=get_post_meta(${rules},'openplug_form_settings',true);array_pop($s['rules']);update_post_meta(${rules},'openplug_form_settings',$s);return 1;`);
  let how = state();
  check('all read', how[0] === 'good' && how[1] === 'No new messages' && how[3] === 'good', JSON.stringify(how));
  php(`update_option('t_fail',1);return 1;`);
  await post({ 'fields[subject]': 'Information' });
  php(`delete_option('t_fail');return 1;`);
  how = state();
  check('an email that did not leave is the first thing said', how[0] === 'bad' && how[1].startsWith('1 message did not reach you') && how[2].some((l) => l.includes('did not reach you by email')) && how[3] === 'critical', JSON.stringify(how));
  html = (await admin.open(PAGE)).text;
  check('also on the page and in the menu', html.includes('1 message did not reach you by email') && /wp-menu-name'>Forms <span class="awaiting-mod count-1/.test(html) && />Messages <span class="awaiting-mod count-1/.test(html) && html.includes('status=unsent'));

  // Trash and back.
  html = (await admin.open(`${PAGE}&tab=forms`)).text;
  const act = (text, what, i) => text.match(new RegExp(`href="([^"]*action=${what}&[^"]*item=${i}&[^"]*)"`))?.[1];
  html = (await admin.follow(await admin.open(act(html, 'trash', id)))).text;
  check('a form goes to the Trash', html.includes('The form is in the Trash') && !(await guest.open(page[2])).text.includes('<form class="openplug-form'));
  html = (await admin.follow(await admin.open(act((await admin.open(`${PAGE}&tab=forms&status=trash`)).text, 'restore', id)))).text;
  check('and comes back, on its pages too', html.includes('The form is back') && (await guest.open(page[2])).text.includes(`name="form" value="${id}"`));

  // People who make pages but do not run the site: an editor, and who has only its own pages.
  php(`add_role('t_pages','Pages',['read'=>true,'edit_pages'=>true,'publish_pages'=>true,'edit_published_pages'=>true]);foreach(['t_editor'=>'editor','t_own'=>'t_pages'] as $n=>$r)wp_insert_user(['user_login'=>$n,'user_pass'=>'admin','role'=>$r,'user_email'=>$n.'@example.test']);return 1;`);
  const editor = new Browser();
  await editor.login('t_editor', 'admin');
  html = (await editor.open(PAGE)).text;
  check('an editor reads the messages, without the settings', html.includes('Your messages') && !html.includes('tab=settings') && /<div class='wp-menu-name'>Forms/.test(html) && clean(html), html.match(/wp-menu-name'>[^<]*Forms/)?.[0]);
  const denied = await editor.post('/wp-admin/options.php', form((await admin.open(`${PAGE}&tab=settings`)).text, 'openplug_forms[_tab]'));
  check('and cannot save them', denied.status !== 302 || !denied.to.includes('updated'), denied.status);
  const own = new Browser();
  await own.login('t_own', 'admin');
  html = (await own.open(PAGE)).text;
  check('who has only its own pages makes forms, and reads no message', !/Your messages|Anna|visitor@/.test(html) && html.includes('Add a form') && clean(html));
  check('nor changes or tests the forms of others', (await own.post('/wp-json/openplug-forms/v1/test', { form: id })).status >= 400 && (await own.open(`/?openplug_forms_preview=${id}`)).status === 403 && !act(html, 'trash', id));
  php(`require_once ABSPATH.'wp-admin/includes/user.php';foreach(['t_editor','t_own'] as $n)wp_delete_user(username_exists($n));remove_role('t_pages');foreach([${id},${rules}] as $i)wp_delete_post($i,true);foreach(get_posts(['post_type'=>'openplug_entry','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $i)wp_delete_post($i,true);return 1;`);
  reset(); mails();
}
