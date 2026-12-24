// Prices, many files, what leaves for other addresses, answers from the inbox. Called by test.mjs, on the same throwaway WordPress.
import { existsSync } from 'node:fs';
import { check, form, php, url } from './lib.mjs';
import { CHROME, open } from './browser.mjs';

const b64 = (s) => `base64_decode('${Buffer.from(s).toString('base64')}')`;
const block = (a) => `<!-- wp:openplug/form-field ${JSON.stringify(a)} /-->`;
const N = '\\OpenPlug\\Forms\\';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

export async function care({ admin, guest, mails, reset }) {
  reset(); mails();
  const made = [];
  const make = (title, fields, settings = {}) => {
    const [id, link] = php(`$i=wp_insert_post(wp_slash(['post_type'=>'openplug_form','post_status'=>'publish','post_title'=>'${title}','post_content'=>${b64(fields.map(block).join('\n'))}]));update_post_meta($i,'openplug_form_settings',json_decode(${b64(JSON.stringify({ to: 'a@example.test', ...settings }))},true));$p=wp_insert_post(['post_type'=>'page','post_title'=>'${title}','post_status'=>'publish','post_content'=>'<!-- wp:openplug/form {"id":'.$i.'} /-->']);return [$i,get_permalink($p),$p];`);
    made.push(id);
    return [id, link.replace(url, '')];
  };
  const submit = async (id, fields) => {
    reset();
    const data = new FormData();
    for (const [key, value] of Object.entries({ form: id, seconds: '9', ...fields })) [].concat(value).forEach((x) => data.append(key, x));
    const answer = await guest.post('/wp-json/openplug-forms/v1/submit', data, { headers: { accept: 'application/json' } });
    try { return { status: answer.status, ...JSON.parse(answer.text.slice(answer.text.indexOf('{'))) }; } catch { return { status: answer.status, text: answer.text }; }
  };
  const last = () => php(`$p=get_posts(['post_type'=>'openplug_entry','numberposts'=>1,'orderby'=>'ID'])[0];return ['id'=>$p->ID,'rows'=>${N}entry_rows($p->ID)];`);

  // Prices.
  const prices = php(`return array_map('${N}amount',['1.000,50','1,000.50','1.000','12,5','0.125','1.000.000','12.50','free','']);`);
  check('a price is read as people write it', prices.join() === '1000.5,1000.5,1000,12.5,0.13,1000000,12.5,,', JSON.stringify(prices));
  const cases = [['0', '-36.9', '1.5'], ['52.45', '-36.90', '86.45'], ['56.52', '-20.71', '451.5'], ['30.93', '-43.65', '561.3'], ['58.75', '247.51', '266.5'], ['0', '0.67', '1.5'], ['0', '1.15', '2.3'], ['10', '0.05', '0.1']];
  const [sum, sumLink] = make('Sums', cases.flatMap(([start, price], i) => [{ type: 'radio', label: `R${i}`, name: `r${i}`, options: 'x\ny' }, { type: 'number', label: `N${i}`, name: `n${i}`, price, showIf: `r${i}`, showIs: 'x' }, { type: 'total', label: `T${i}`, name: `t${i}`, price: start, currency: 'EUR', showIf: `r${i}`, showIs: 'x' }]));
  const alone = php(`$r=[];foreach(json_decode('${JSON.stringify(cases)}') as $c)$r[]=${N}total_of(['price'=>$c[0]],['n'=>['type'=>'number','price'=>$c[1]]],['n'=>$c[2]]);return $r;`);
  check('half a cent always goes up', alone.join() === '-55.35,-3137.55,-9294.04,-24469.81,66020.17,1.01,2.65,10.01', alone.join());
  if (existsSync(CHROME)) {
    const b = await open();
    try {
      await b.go(sumLink);
      const seen = await b.run(`(async()=>{const c=${JSON.stringify(cases)};const f=document.querySelector('form.openplug-form');const r=[];for(let i=0;i<c.length;i++){f.querySelectorAll('input[type=radio]').forEach(x=>{x.checked=x.name==='fields[r'+i+']'&&x.value==='x';});const n=f.elements['fields[n'+i+']'];n.value=c[i][2];n.dispatchEvent(new Event('input',{bubbles:true}));r.push(Number(f.querySelector('[data-field=t'+i+'] output').dataset.sum)/100);}return r.join();})()`);
      check('browser: the total is the one of the site, to the cent', seen === alone.join(), `${seen} ${alone.join()}`);
      // The price changes while the page is open.
      const [shop, shopLink] = make('Shop', [{ type: 'number', label: 'How many', name: 'n', price: '10' }, { type: 'total', label: 'Total', name: 'total', currency: 'EUR' }]);
      await b.go(shopLink);
      await b.run(`document.querySelector('[name="fields[n]"]').focus()`);
      await b.send('Input.insertText', { text: '3' });
      php(`$p=get_post(${shop});wp_update_post(wp_slash(['ID'=>${shop},'post_content'=>str_replace('"price":"10"','"price":"12"',$p->post_content)]));return 1;`);
      reset();
      await sleep(2100);
      await b.run(`document.querySelector('form.openplug-form').requestSubmit()`);
      await b.until(`document.querySelector('.openplug-form__status').dataset.state==='ok'`);
      const total = last().rows.total.value;
      check('browser: who reads the message knows that the visitor saw another total', total.startsWith('€36.00') && total.includes('€30.00'), total);
      await b.go(shopLink);
      await b.run(`document.querySelector('[name="fields[n]"]').focus()`);
      await b.send('Input.insertText', { text: '2' });
      reset();
      await sleep(2100);
      await b.run(`document.querySelector('form.openplug-form').requestSubmit()`);
      await b.until(`document.querySelector('.openplug-form__status').dataset.state==='ok'`);
      check('browser: and nothing is added when it is the same', last().rows.total.value === '€24.00', last().rows.total.value);
      check('browser: no errors with prices', b.errors.length === 0, b.errors.join('\n'));
    } finally { await b.close(); }
  }
  let answer = await submit(sum, { 'fields[r0]': 'x', 'fields[n0]': '1e999' });
  check('a number without end is refused', answer.status === 422 && Object.keys(answer.errors ?? {}).join() === 'n0', JSON.stringify(answer));

  // More files than PHP takes at a time: it leaves the others out, and nobody would know.
  const most = php(`return (int)ini_get('max_file_uploads');`); // Of the command line: the site has the same php.ini.
  const [album] = make('Album', [1, 2, 3].map((n) => ({ type: 'file', label: `F${n}`, name: `f${n}`, max: '10' })));
  const dot = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
  const files = (count) => Object.fromEntries([1, 2, 3].map((n) => [`fields[f${n}][]`, [...Array(count)].map((_, i) => new File([dot], `p${n}-${i}.png`, { type: 'image/png' }))]));
  const kept = () => php(`return count(get_posts(['post_type'=>'openplug_entry','post_parent'=>${album},'numberposts'=>-1]));`);
  if (most < 30) {
    answer = await submit(album, { ...files(10), opform_files: '30' });
    check('files that got lost on the way are said, and nothing is half received', answer.status === 413 && answer.message?.includes('Not all the files arrived') && kept() === 0, JSON.stringify(answer));
  }
  answer = await submit(album, { ...files(3), opform_files: '9' });
  check('all of them arrive when they are fewer', answer.ok === true && kept() === 1 && Object.values(last().rows).every((row) => row.files.length === 3), JSON.stringify(answer));

  // Where answers can go.
  const places = php(`return array_map(function($i){return ${N}leads_outside('https://'.(strpos($i,':')===false?$i:"[$i]").'/x');},array_combine($l=['127.0.0.1','2130706433','127.1','10.1.2.3','172.20.0.1','192.168.1.1','169.254.169.254','100.64.0.1','192.0.0.1','198.18.0.1','224.0.0.1','255.255.255.255','0.0.0.0','::1','::','::7f00:1','::ffff:127.0.0.1','::ffff:7f00:1','64:ff9b::7f00:1','2002:7f00:1::','2001:0:7f00:1::','fe80::1','fec0::1','fd12::1','ff02::1','localhost','8.8.8.8','1.1.1.1','2606:4700::1111'],$l));`);
  check('nothing leaves for the network of the server, however it is written', Object.entries(places).filter(([, outside]) => outside).map(([ip]) => ip).join() === '8.8.8.8,1.1.1.1,2606:4700::1111', JSON.stringify(places));

  // A pretend program: it writes down what it gets, and answers what the test wants.
  php(`file_put_contents(WPMU_PLUGIN_DIR.'/w.php','<?php add_filter("pre_http_request",function($r,$a,$u){if(strpos($u,"https://8.8.8.8/")!==0)return $r;$l=get_option("t_http",[]);$l[]=[$u,json_decode($a["body"],true),$a["headers"],$a["redirection"]];update_option("t_http",$l,false);$c=(int)get_option("t_code",200);return ["headers"=>[],"body"=>"","response"=>["code"=>$c,"message"=>""],"cookies"=>[],"filename"=>null];},10,3);');return 1;`);
  const got = () => php(`$l=get_option('t_http',[]);delete_option('t_http');return $l;`);
  const code = (n) => php(`update_option('t_code',${n});return 1;`);
  const jobs = () => php(`return array_map(function($j){return [$j['tries'],$j['due']?(int)round(($j['due']-time())/60):0];},array_values(${N}deliveries()));`);
  const due = () => php(`foreach(${N}deliveries() as $n=>$j){$j['due']=$j['due']?time()-1:0;update_option($n,$j,false);}${N}run_deliveries();return 1;`);
  const hook = (id, to) => php(`$s=${N}form_settings(${id});$s['webhook']='${to}';update_post_meta(${id},'openplug_form_settings',$s);return 1;`);
  const [elsewhere] = make('Elsewhere', [{ type: 'text', label: 'Name', name: 'name' }], { webhook: 'https://8.8.8.8/one' });
  code(302);
  await submit(elsewhere, { 'fields[name]': 'Ann' });
  due();
  let sent = got();
  check('an address that sends to another one is not followed', sent.length >= 1 && sent.every(([to, , , follow]) => to === 'https://8.8.8.8/one' && follow === 0) && sent[0][1].fields.name === 'Ann' && /^sha256=[0-9a-f]{64}$/.test(sent[0][2]['X-OPForms-Signature']), JSON.stringify(sent));
  code(500);
  const waits = [];
  for (let i = 0; i < 6; i++) { waits.push(jobs()[0]?.join('/')); due(); }
  check('it tries five times, always later, then stops', waits.at(-1) === '5/0' && new Set(waits).size >= 4 && jobs()[0]?.join('/') === '5/0', waits.join());
  got();
  // Many that nobody tries any more must not hide a new one.
  php(`for($i=0;$i<205;$i++)add_option('openplug_forms_job_'.bin2hex(random_bytes(8)),['kind'=>'webhook','form'=>${elsewhere},'entry'=>0,'url'=>'https://8.8.8.8/one','body'=>['n'=>$i],'email'=>'','tries'=>5,'due'=>0,'at'=>time(),'problem'=>'x'],'',false);return 1;`);
  await submit(elsewhere, { 'fields[name]': 'New one' });
  due();
  sent = got();
  check('a new one leaves also behind many that were lost', sent.some(([, body]) => body.fields?.name === 'New one'), JSON.stringify(sent).slice(0, 300));
  php(`foreach(${N}deliveries() as $n=>$j)if(!$j['due'])delete_option($n);return 1;`);
  // The address is corrected, then taken away, while something waits.
  hook(elsewhere, 'https://8.8.8.8/two');
  due();
  sent = got();
  check('what waits goes to the address of now', sent.length > 0 && sent.every(([to]) => to === 'https://8.8.8.8/two'), JSON.stringify(sent).slice(0, 300));
  hook(elsewhere, '');
  code(200);
  due();
  sent = got();
  const said = php(`return get_post_meta(${last().id},'_openplug_sent',true)['webhook']['problem'];`);
  check('an address taken away receives nothing more', sent.length === 0 && jobs().length === 0 && said.includes('does not send there any more'), JSON.stringify([sent, said]));
  php(`unlink(WPMU_PLUGIN_DIR.'/w.php');delete_option('t_code');delete_option('t_http');return 1;`);

  // Answers from the inbox.
  const [ask] = make('Ask', [{ type: 'email', label: 'Email', name: 'email' }, { type: 'textarea', label: 'Words', name: 'words' }]);
  await submit(ask, { 'fields[email]': 'visitor@example.test', 'fields[words]': 'Hello' });
  mails();
  const entry = last().id;
  const view = `/wp-admin/admin.php?page=openplug-forms&tab=messages&view=${entry}`;
  const write = async (changes) => { const box = form((await admin.open(view)).text, 'id="opforms-text"').filter(([key]) => key !== 'what'); return Object.entries({ what: 'answer', ...changes }).reduce((all, [key, value]) => [...all.filter(([name]) => name !== key), [key, value]], box); };
  const twice = await write({ text: 'We open at nine.' });
  await Promise.all([admin.post(view, twice), admin.post(view, twice)]);
  const talk = () => php(`wp_cache_flush();return ${N}talk(${entry});`);
  check('an answer sent with two clicks leaves once', talk().length === 1 && mails().filter((mail) => mail.to === 'visitor@example.test').length === 1, JSON.stringify(talk()));
  php(`update_option('t_fail',1);return 1;`);
  const failed = await admin.follow(await admin.post(view, await write({ text: 'And at ten.', subject: 'My own words' })));
  check('an answer that did not leave comes back whole, with its subject', failed.text.includes('>And at ten.</textarea>') && failed.text.includes('value="My own words"') && failed.text.includes('class="opforms-subject" open'), failed.text.match(/<textarea[\s\S]{0,300}/)?.[0]);
  php(`delete_option('t_fail');return 1;`);
  await admin.post(view, await write({ text: 'And at ten.', subject: 'My own words' }));
  const again = mails().filter((mail) => mail.to === 'visitor@example.test');
  check('and leaves when one tries again', again.length === 1 && again[0].subject === 'My own words' && again[0].message.startsWith('And at ten.'), JSON.stringify(again));

  php(`foreach([${made.join()}] as $i){foreach(get_posts(['post_type'=>'openplug_entry','post_parent'=>$i,'post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $e)wp_delete_post($e,true);wp_delete_post($i,true);}return 1;`);
  mails(); reset();
}
