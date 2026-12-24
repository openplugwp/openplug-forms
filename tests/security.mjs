// What a stranger could try against the forms. Called by test.mjs, on the same throwaway WordPress.
import { Browser, check, php } from './lib.mjs';

const text = (s) => `base64_decode('${Buffer.from(s).toString('base64')}')`;
const make = (title, blocks, settings) => php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'${title}','post_content'=>${text(blocks.map((a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`).join('\n'))}]));update_post_meta($i,'openplug_form_settings',${settings});return $i;`);

/** `mails` returns and empties the caught messages, `reset` clears the counters. */
export async function security({ admin, guest, mails, reset }) {
  const post = async (fields) => JSON.parse((await guest.post('/wp-json/openplug-forms/v1/submit', { seconds: '9', ...fields }, { headers: { accept: 'application/json' } })).text);
  const id = make('Safe', [
    { type: 'text', label: 'Name', name: 'name' }, { type: 'email', label: 'Email', name: 'email' }, { type: 'textarea', label: 'Message', name: 'message' },
  ], `['to'=>'a@example.test','reply'=>true,'reply_subject'=>'Hello {name}','reply_message'=>"You wrote:\\n{all}"]`);

  // Checking a web address must not make the server look for it.
  const looked = php(`$n=0;add_filter('http_request_host_is_external',function($x) use(&$n){$n++;return $x;});$f=\\OpenPlug\\Forms\\field_attributes(['type'=>'url']);$r=[];foreach(['http://127.0.0.1/x','example.com/a?b=1','https://perché.it','nothing','http://','javascript:alert(1)'] as $u){$v=\\OpenPlug\\Forms\\clean_value($f,$u);$r[]=is_wp_error($v)?0:$v;}return [$n,$r];`);
  check('no lookup of the addresses people write', looked[0] === 0, looked[0]);
  check('web addresses', looked[1][1] === 'https://example.com/a?b=1' && String(looked[1][2]).startsWith('https://perch') && looked[1].slice(3).every((v) => v === 0), JSON.stringify(looked[1]));

  // Text made to keep the server busy.
  const slow = php(`$n=60000;$t=microtime(true);$v=\\OpenPlug\\Forms\\clean_value(\\OpenPlug\\Forms\\field_attributes(['type'=>'textarea']),str_repeat('%2',$n).str_repeat('5',$n));return [is_wp_error($v),microtime(true)-$t];`);
  check('endless text refused at once', slow[0] && slow[1] < 0.5, slow);

  // A form that does not ask for files, and somebody who pretends to have an old copy of it that did.
  reset();
  const stranger = new FormData();
  for (const [k, v] of Object.entries({ form: id, seconds: '9', opform_version: 'old', 'fields[message]': 'With a file' })) stranger.append(k, v);
  stranger.append('fields[cv]', new Blob([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')]), 'cv.png');
  const files = () => php(`return count((array)glob(\\OpenPlug\\Forms\\files_folder().'/*'));`);
  const had = files();
  const arrived = JSON.parse((await guest.post('/wp-json/openplug-forms/v1/submit', stranger, { headers: { accept: 'application/json' } })).text);
  const kept = php(`$p=get_posts(['post_type'=>'openplug_entry','post_status'=>'any','post_parent'=>${id},'numberposts'=>1]);return \\OpenPlug\\Forms\\entry_rows($p[0]->ID);`);
  check('no files where the form does not ask for them', arrived.ok && files() === had && kept.message?.value === 'With a file' && !kept.cv?.file && kept.cv?.value.includes('not kept'), JSON.stringify([arrived, had, kept]));

  // Many messages at the same moment.
  reset();
  mails();
  const together = await Promise.all(Array.from({ length: 30 }, (_, i) => post({ form: id, 'fields[message]': `m${i}` })));
  const passed = together.filter((a) => a.ok).length;
  check('the limit holds when messages arrive together', passed === 10, passed);
  mails();

  const who = php(`$a=[];foreach([['2001:db8:1:2::1','2001:db8:1:2:aaaa::9'],['2001:db8:1:2::1','2001:db8:1:3::1'],['192.0.2.1','192.0.2.2'],['192.0.2.1','::ffff:192.0.2.1']] as $p)$a[]=\\OpenPlug\\Forms\\connection($p[0])===\\OpenPlug\\Forms\\connection($p[1]);return $a;`);
  check('one connection, many IPv6 addresses', who.join() === 'true,false,false,true', who);

  // The automatic answer as a way to write to other people.
  reset();
  const row = (v) => `['name'=>['label'=>'Name','type'=>'text','value'=>${text(v)}],'email'=>['label'=>'Email','type'=>'email','value'=>$to],'message'=>['label'=>'Message','type'=>'textarea','value'=>${text('Win at https://evil.example/pay or www.evil.example, 3.5 euro')}]]`;
  const answer = (list) => php(`$f=get_post(${id});foreach(${list} as $to)\\OpenPlug\\Forms\\send_answer($f,\\OpenPlug\\Forms\\form_settings(${id}),${row('Go to evil.example')});return 1;`);
  answer(`['v.ictim@gmail.com','victim+1@gmail.com','Victim+2@gmail.com','vic.tim@googlemail.com','victim+3@gmail.com']`);
  let sent = mails();
  check('one mailbox, many spellings', sent.length === 3, sent.length);
  check('no links from strangers in the answer', sent.every((m) => !/https?:|\w\.example/.test(m.subject + m.message) && m.message.includes('3.5 euro')), sent[0]?.message);
  reset();
  answer(`array_map(function($n){return "p$n@example.test";},range(1,110))`);
  sent = mails();
  check('answers have a limit for the whole site', sent.length === 100, sent.length);
  reset();
  await post({ form: id, 'fields[message]': 'See https://good.example/x' });
  check('the notification keeps the links', mails()[0]?.message.includes('https://good.example/x'));

  // Two fields with a number as a name.
  const names = make('Numbers', [{ type: 'text', label: '2' }, { type: 'text', label: '2', required: true }], `['to'=>'a@example.test']`);
  const both = php(`preg_match_all('/name="fields\\[([^\\]]+)\\]"/',do_shortcode('[opforms id="${names}"]'),$m);return [$m[1],array_map('strval',array_keys(\\OpenPlug\\Forms\\form_fields(${names})))];`);
  check('page and server agree on the names', both[0].join() === '2,2_2' && both[0].join() === both[1].join(), JSON.stringify(both));

  // Formulas in the export, also where cells are divided by semicolons.
  await post({ form: id, 'fields[name]': "x;=cmd|'/C'!A0", 'fields[message]': 'a\n=1+1\n\n-2+3;@b' });
  const list = (await admin.open(`/wp-admin/admin.php?page=openplug-forms&tab=messages&form=${id}`)).text;
  const csv = (await admin.open(list.match(/href="([^"]*openplug_forms_export[^"]*)"/)[1])).text;
  check('no formulas in the export', csv.includes("x;'=cmd") && !/(^|[;\t\r\n])\s*[=+\-@]/.test(csv), csv.slice(0, 500));

  // People who can write posts, but not forms.
  php(`$u=username_exists('writer');if(!$u)$u=wp_insert_user(['user_login'=>'writer','user_pass'=>'admin','role'=>'contributor','user_email'=>'w@example.test']);return $u;`);
  const writer = new Browser();
  await writer.login('writer', 'admin');
  const editor = (await writer.open('/wp-admin/post-new.php')).text;
  check('address of the admin only for who edits forms', editor.includes('window.openplugForms') && !editor.includes('admin@example.test'));
  const entry = php(`return get_posts(['post_type'=>'openplug_entry','post_parent'=>${id}])[0]->ID;`);
  const closed = [`/wp-admin/admin.php?page=openplug-forms&tab=messages&view=${entry}`, `/wp-admin/admin.php?page=openplug-forms`, `/wp-admin/post.php?post=${entry}&action=edit`, `/wp-json/wp/v2/openplug_form/${id}`, `/wp-json/wp/v2/openplug_form/${id}/revisions`, `/?p=${entry}`, `/?post_type=openplug_entry&p=${entry}`, '/?post_type=openplug_entry&feed=rss2', '/?s=good.example'];
  for (const address of closed) {
    for (const person of [guest, writer]) check(`closed: ${address}`, !/good\.example\/x|a@example\.test/.test((await person.open(address)).text));
  }
  reset();
}
