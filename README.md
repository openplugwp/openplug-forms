# OPForms

**Forms ready in two steps, with every message kept on your site.**

Choose a ready-made form by its picture, write who gets the messages, choose the page: done. Every word and every field can then be changed directly on the form.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![A contact form on a page, in the style of the theme](.github/screenshot.png)

## What it does

- 41 ready-made forms, chosen by their picture or found by a word: contact, quote, booking, order from a list, gift card, event, membership with signature, survey, complaint, job application and more. Choose one, write who gets the messages and which page it goes on, and it works.
- The form as visitors see it, beside the one you are changing, on a computer or on a phone. Then a real test in one click that also shows you the email that arrived.
- Change the form directly on the form: click and write, drag, paste a list of choices.
- Forms in steps, with a progress bar, Back and Next: add “New step” between the fields. Or one question at a time, with a switch. If you like, what people write stays in their browser until they send it.
- Prices on the choices, and a total that changes while people choose. It is worked out again on your site when the form arrives.
- Stars, a full address, a signature with a finger or the mouse (or typed), and up to 10 files in one field, with their pictures.
- Answer from the message itself: the answer leaves by email and stays there. With private notes, a star, and what is still to answer.
- Send the answers elsewhere too, if you want: another program (webhook), a team chat, or your newsletter in Mailchimp or Brevo, only for who ticks its consent. In the background, and tried again if it does not work.
- Copies the forms you made with the other plugins people use most, as drafts to look at.
- Text, email, phone, long text, menus, choices, consent, number, date, time, web address, file and hidden fields.
- Fields that show only after a certain answer.
- Fields next to each other, or in columns and groups, like any other block.
- The right person for each message: if the subject is Repairs, write to the workshop. The visitor can read a different answer too.
- Tidy emails with the logo of your site, and an automatic answer to the visitor.
- Colors, fonts and buttons of your theme, or your own: each part has its style controls where the form is on a page.
- Messages in the dashboard, with search, filter by form and a spreadsheet to download. New ones are counted in the menu.
- If an email does not leave, you are told, the message says why, and it can be sent again.
- A message sent twice by mistake, with a double click or a bad connection, arrives once.
- Works without JavaScript, where what was typed is still there after a mistake, and with page caches, also when they show a form as it was before you changed it.
- Messages can be deleted automatically after some days, and are part of the WordPress tools to export and erase personal data.

## Spam

A hidden field, a timer, a limit for each connection, a limit of links and the blocked words of WordPress. Nothing is sent to other services.

The automatic answer cannot be used to disturb other people: each address gets at most 3 in an hour, the whole site sends at most 100, and the links visitors write do not open.

What looks like spam is not thrown away: it waits 30 days in Messages, Spam, without attached files. If a real message ends up there, one click brings it back and sends you its email.

## Who receives the messages

The addresses are only those you write in the form: nothing a visitor sends can add one, or change it.

## Files

Kept with random names in a folder closed to visitors, and deleted with the message. On Nginx the folder cannot be closed by the plugin: only the random names protect the files.

## Install

Clone the repository into the plugins folder of your site, then activate OPForms from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-forms.git wp-content/plugins/openplug-forms
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-forms` and copy it to `wp-content/plugins`.

## First steps

1. Open **Forms** in the menu and choose the form that is closest to what you need. To start from nothing: **Start from an empty form**.
2. Write who gets the messages and choose where the form goes: on a new page, on one that is already there, or later.
3. Press **Send a test**: the form is filled in and sent for real, and you see the email that arrives.
4. To change it, press **Change the form**: click on a word and write. On the page, the **Styles** tab of the block changes colors, fields and button.

## Your data

- Forms and messages, as private content of your site, and the files people send. Messages stay until you delete them, unless you set a number of days. You can also choose not to keep them.
- The messages can be read by who can edit the pages of other people: administrators, editors and, in a shop, its managers.
- To stop floods, a scrambled form of the visitor's address is counted for a short time. It is never saved with the message.
- Without JavaScript, what was typed in a form with a mistake waits for the page to load again: it is deleted as soon as it is shown, or after 10 minutes.
- For its work it contacts no other server, unless you choose it in a form: then the answers go to the address you write (webhook or chat), or the email address and the name of who ticks the consent go to Mailchimp (api.mailchimp.com) or Brevo (api.brevo.com). The keys of these services are kept encrypted. What did not arrive is kept for 30 days, to send it again.
- Answers and private notes stay with the message: they are deleted, exported and erased together with it.
- With “Keep what they write until they send it”, the draft is only in the browser of the visitor, for three days, without files, signatures and consents.
- The logo in the emails is a picture of your site: mail programs load it from there when the email is opened. Without a logo there is only the name.
- The address that receives the forms stays open also if the site closes the REST API to visitors. It only receives.
- Deleting the plugin **deletes forms, messages and files**. Export the messages first if you need them.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- Payments: the total is what people see and you receive, not a charge.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-forms/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_forms_received` fires when a form is received.
- `openplug_forms_value` filters or refuses the value of a field.
- `openplug_forms_spam` decides whether a message is spam.
- `openplug_forms_mail` filters the notification, as plain text. If you change its text, the email leaves as plain text only.
- `openplug_forms_answers` changes how many automatic answers the site sends in an hour.
- `openplug_forms_ip` gives the address of the visitor, for sites behind a proxy that does not pass it on.
- `openplug_forms_file_types` filters the files people can send.
- `openplug_forms_blocks` filters the blocks offered in the editor of a form, besides its fields.
- A webhook receives JSON with `form`, `form_id`, `id`, `date`, `page`, `test`, `fields` and `labels`. The header `X-OPForms-Signature` is `sha256=` and the HMAC of the body, with the secret written on the page of the form.
- In the browser, the event `openplug-forms:sent` helps count conversions.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

The checks in the browser need Chrome too: write its path in `CHROME`. Without it they are skipped.

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/settings.php`, `.css` and `.js`, `includes/suite.php`, `includes/actions.php`, `includes/leave.php` and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
