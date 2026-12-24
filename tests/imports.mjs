// Forms of other plugins, as their own code writes them in the database (Contact Form 7 6.2, WPForms Lite 2.0,
// Forminator 1.59, Fluent Forms 7.0). Called by test.mjs, on the same throwaway WordPress.
import { check, php } from './lib.mjs';

const b64 = (s) => `base64_decode('${Buffer.from(s).toString('base64')}')`;
const json = (value) => `json_decode(${b64(JSON.stringify(value))},true)`;
const by = (read, label) => read.fields.find((field) => field.label === label) ?? {};
const N = '\\OpenPlug\\Forms\\';

export async function imports({ mails, reset }) {
  reset(); mails();
  const old = (type, title, content = '') => `wp_insert_post(wp_slash(['post_type'=>'${type}','post_status'=>'publish','post_title'=>'${title}','post_content'=>${b64(content)}]))`;
  const read = (key) => php(`${N}load_admin();$r=${N}read_foreign('${key}');$r['title']=${N}forms_to_import()['${key}']['title'];return $r;`);

  // Contact Form 7.
  const cf7 = (text, mail, second = false) => php(`$i=${old('wpcf7_contact_form', 'Old')};update_post_meta($i,'_form',${b64(text)});update_post_meta($i,'_mail',${json(mail)});update_post_meta($i,'_mail_2',['active'=>${second}]);update_post_meta($i,'_messages',['mail_sent_ok'=>'Thanks <b>a lot</b> &amp; bye.']);return $i;`);
  const a = cf7(`<label>Name [text* your-name]</label>
<label>Day [date* day-1 min:today max:today+30days]</label> <label>Other day [date day-2 min:2026-01-01]</label>
<label>Many [select menu-1 multiple "A" "B"]</label> <label>First [select* menu-2 first_as_label "Pick one" "A" "B"]</label>
<label>One [radio radio-1 default:2 "One" "Two"]</label> <label>Country [select land data:countries]</label>
<label>Words [textarea words 40x10]Dear all,[/textarea]</label>
[acceptance acc-1] I agree with the <a href="https://example.org/privacy">privacy policy</a> and the <a href="#">rules</a>. [/acceptance] [submit "Go"]`, { recipient: 'Boss <boss@example.org>, [your-name]', subject: 'New: [your-name]' }, true);
  let form = read(`cf7:${a}`);
  check('import: several choices stay several, the first word is only a word', by(form, 'Many').type === 'checkboxes' && by(form, 'First').placeholder === 'Pick one' && by(form, 'First').options === 'A\nB' && by(form, 'One').value === 'Two', JSON.stringify(form.fields));
  check('import: a day counted from today is said, not copied', !by(form, 'Day').min && by(form, 'Other day').min === '2026-01-01' && ['Day (min:today)', 'Day (max:today+30days)', 'Country', 'the automatic answer'].every((x) => form.lost.includes(x)), JSON.stringify(form.lost));
  check('import: a consent keeps its link, without those that lead nowhere', form.fields.some((x) => x.type === 'checkbox' && x.required && x.label === 'I agree with the <a href="https://example.org/privacy">privacy policy</a> and the rules.'), JSON.stringify(form.fields));
  check('import: words of a long text, thanks and address', by(form, 'Words').value === 'Dear all,' && form.thanks === 'Thanks a lot & bye.' && form.button === 'Go' && php(`${N}load_admin();return ${N}clean_addresses(${b64(form.to)});`) === 'boss@example.org', JSON.stringify(form));
  // The address is the answer that was chosen.
  const routed = cf7('<label>Mail [email* mail-1]</label> <label>Who [select* who-1 "Sales|sales@example.test" "Help & care|help@example.test"]</label>', { recipient: '[who-1]', subject: '' });
  const taken = php(`${N}load_admin();$r=${N}import_form('cf7:${routed}');$t=${N}run_test($r['id'],null,null,null,1);return [$r,${N}form_settings($r['id'])['rules'],$t['ok'],$t['mails'][0]['to']];`);
  check('import: an address for each answer becomes a rule that works', taken[0].lost.length === 0 && taken[1].length === 2 && taken[2] === true && taken[3] === 'help@example.test', JSON.stringify(taken));

  // WPForms.
  const list = (...words) => Object.fromEntries(words.map((label, i) => [i + 1, { label, value: '', image: '' }]));
  const fields = [
    { type: 'select', label: 'Several', choices: list('S1', 'S2'), multiple: '1' }, { type: 'radio', label: 'Radio', choices: { 1: { label: 'R1' }, 2: { label: 'R2', default: '1' } } },
    { type: 'number', label: 'Num', min: '2', max: '9', default_value: '4' }, { type: 'date-time', label: 'Hour', format: 'time' }, { type: 'date-time', label: 'Both', format: 'date-time' },
    { type: 'file-upload', label: 'Files', max_file_number: '3' }, { type: 'rating', label: 'Rate', scale: '7' }, { type: 'address', label: 'Where', scheme: 'us' }, { type: 'hidden', label: 'Page', default_value: '{page_url}' },
    { type: 'payment-single', label: 'Fee', price: '12.50', format: 'single' }, { type: 'payment-single', label: 'Offer', format: 'user' }, { type: 'text', label: 'Later', conditional_logic: '1' },
    { type: 'gdpr-checkbox', label: 'GDPR', choices: { 1: { label: 'I consent, see <a href="https://example.org/p">policy</a>' } } },
  ];
  const w = php(`return ${old('wpforms', 'WPF', JSON.stringify({ fields: Object.fromEntries(fields.map((f, i) => [i, { id: String(i), ...f }])), settings: { submit_text: 'Go', notifications: { 1: { email: '{admin_email}, sales@example.org' } }, confirmations: { 1: { type: 'message', message: '<p>Thanks &amp; bye</p><p>Ann</p>' } } } }))};`);
  form = read(`wpforms:${w}`);
  check('import: choices, limits and times of WPForms', by(form, 'Several').type === 'checkboxes' && by(form, 'Radio').value === 'R2' && by(form, 'Num').min === '2' && by(form, 'Num').max === '9' && by(form, 'Num').value === '4' && by(form, 'Hour').type === 'time' && by(form, 'Both').type === 'date' && by(form, 'Both (Time)').type === 'time', JSON.stringify(form.fields));
  check('import: how many files and stars, and the parts of an address', by(form, 'Files').max === '3' && by(form, 'Rate').max === '7' && !by(form, 'Where').parts.includes('country'), JSON.stringify(form.fields));
  check('import: what is always charged cannot be left out, and a free amount is a number', by(form, 'Fee').required === true && by(form, 'Fee').price === '12.50' && by(form, 'Offer').type === 'number' && by(form, 'Offer').price === '1', JSON.stringify(form.fields));
  check('import: words only that plugin fills in are left out, and it is said', !form.fields.some((x) => x.label === 'Page') && Object.values(form.lost).includes('Page') && Object.values(form.lost).includes('the conditions that show or hide fields') && form.thanks === 'Thanks & bye\nAnn', JSON.stringify([form.lost, form.thanks]));

  // Forminator.
  const m = php(`$i=${old('forminator_forms', 'my-form')};update_post_meta($i,'forminator_form_meta',${json({
    fields: [
      { element_id: 'name-1', type: 'name', field_label: 'Name', multiple_name: 'true', fname: 'true', lname: 'true', prefix: '', fname_label: 'First Name', lname_label: 'Last Name', fname_required: '1' },
      { element_id: 'select-1', type: 'select', value_type: 'multiselect', field_label: 'Multi', options: [{ label: 'O1' }, { label: 'O2' }] }, { element_id: 'slider-1', type: 'slider', field_label: 'Slide', slider_min: '1', slider_max: '9' },
      { element_id: 'number-1', type: 'number', field_label: 'Between', limit_min: '2', limit_max: '8' }, { element_id: 'rating-1', type: 'rating', field_label: 'Eight', max_rating: '8' }, { element_id: 'hidden-1', type: 'hidden', default_value: 'user_ip' },
      { element_id: 'upload-1', type: 'upload', field_label: 'Files', 'file-type': 'multiple', 'file-limit': 'custom', 'file-limit-input': '3', conditions: [{ element_id: 'number-1', rule: 'is', value: '3' }] },
      { element_id: 'address-1', type: 'address', field_label: 'Where', street_address: 'true', address_city: 'true', address_country: '', street_address_required: '1' },
    ],
    settings: { formName: 'My form & more', submitData: { 'custom-submit-text': 'Go' } },
    behaviors: [{ 'submission-behaviour': 'behaviour-thankyou', 'thankyou-message': 'Thanks!' }], notifications: [{ 'email-recipients': 'default', recipients: 'shop@example.org' }],
  })});return $i;`);
  form = read(`forminator:${m}`);
  check('import: title, address and thanks of Forminator', form.title === 'My form & more' && form.to === 'shop@example.org' && form.thanks === 'Thanks!', JSON.stringify(form));
  check('import: its names, choices, limits and files', by(form, 'First Name').required === true && by(form, 'Last Name').autocomplete === 'family-name' && by(form, 'Multi').type === 'checkboxes' && by(form, 'Slide').max === '9' && by(form, 'Between').min === '2' && by(form, 'Eight').max === '8' && by(form, 'Files').max === '3' && by(form, 'Where').parts === 'street,city' && by(form, 'Where').required === true, JSON.stringify(form.fields));

  // Fluent Forms: tables of its own.
  const f = php(`global $wpdb;$wpdb->query("CREATE TABLE {$wpdb->prefix}fluentform_forms (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255), form_fields LONGTEXT)");$wpdb->query("CREATE TABLE {$wpdb->prefix}fluentform_form_meta (id INT AUTO_INCREMENT PRIMARY KEY, form_id INT, meta_key VARCHAR(255), value LONGTEXT)");
    $wpdb->insert($wpdb->prefix.'fluentform_forms',['title'=>'Support','form_fields'=>${b64(JSON.stringify({ fields: [
    { element: 'select', attributes: { name: 'department', value: 'dev' }, settings: { label: 'Department', placeholder: '- Select -', validation_rules: { required: { value: true } } }, options: { web: 'Web Design', dev: 'DevOps' } },
    { element: 'input_radio', attributes: { name: 'way', value: '' }, settings: { label: 'Way', advanced_options: [{ label: 'Mail', value: 'm' }, { label: 'Phone', value: 'p' }] } },
    { element: 'input_date', attributes: { name: 'when' }, settings: { label: 'When', date_format: 'd/m/Y H:i' } }, { element: 'input_number', attributes: { name: 'n' }, settings: { label: 'N', validation_rules: { min: { value: '1' }, max: { value: '5' } }, conditional_logics: { status: true } } },
    { element: 'ratings', attributes: { name: 'r' }, settings: { label: 'Rate' }, options: { 1: 'a', 2: 'b', 3: 'c', 4: 'd' } }, { element: 'custom_submit_button', settings: { button_ui: { text: 'Pay {payment_total}' } } },
  ], submitButton: { settings: { button_ui: { text: 'Submit' } } } }))}]);$i=$wpdb->insert_id;
    foreach([['formSettings',${b64(JSON.stringify({ confirmation: { redirectTo: 'samePage', messageToShow: '<p>We got it</p>' } }))}],['notifications',${b64(JSON.stringify({ sendTo: { type: 'field', field: 'email' } }))}],['notifications',${b64(JSON.stringify({ sendTo: { type: 'email', email: '{wp.admin_email}, desk@example.org' } }))}]] as $m)$wpdb->insert($wpdb->prefix.'fluentform_form_meta',['form_id'=>$i,'meta_key'=>$m[0],'value'=>$m[1]]);return $i;`);
  form = read(`fluent:${f}`);
  check('import: choices of Fluent Forms, written in the old way and in the new one', by(form, 'Department').options === 'Web Design\nDevOps' && by(form, 'Department').value === 'DevOps' && by(form, 'Department').placeholder === '- Select -' && by(form, 'Way').options === 'Mail\nPhone', JSON.stringify(form.fields));
  check('import: who gets its messages and the thanks', form.to.endsWith(', desk@example.org') && !form.to.includes('{') && form.thanks === 'We got it' && form.button === 'Pay' && Object.values(form.lost).join() === 'the conditions that show or hide fields', JSON.stringify(form));
  check('import: its days, limits and stars', by(form, 'When').type === 'date' && by(form, 'When (Time)').type === 'time' && by(form, 'N').max === '5' && by(form, 'Rate').max === '4', JSON.stringify(form.fields));
  const tried = php(`${N}load_admin();$r=[];foreach(['cf7:${a}','wpforms:${w}','forminator:${m}','fluent:${f}'] as $k){$i=${N}import_form($k);$t=${N}run_test($i['id']);$r[$k]=[$t['ok'],$t['mails'][0]['to']??$t['message'],get_post_status($i['id'])];}return $r;`);
  check('import: every copy is a draft that can be sent, to the people of before', Object.values(tried).every(([ok, , state]) => ok === true && state === 'draft') && Object.values(tried).map((x) => x[1]).join(';').includes('shop@example.org') && tried[`cf7:${a}`][1] === 'boss@example.org', JSON.stringify(tried));
  php(`global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}fluentform_forms,{$wpdb->prefix}fluentform_form_meta");foreach(get_posts(['post_type'=>['wpcf7_contact_form','wpforms','forminator_forms'],'post_status'=>'any','numberposts'=>-1,'fields'=>'ids']) as $i)wp_delete_post($i,true);foreach(get_posts(['post_type'=>'openplug_form','post_status'=>'any','numberposts'=>-1,'fields'=>'ids','meta_key'=>'_openplug_from']) as $i)wp_delete_post($i,true);return 1;`);
  mails(); reset();
}
