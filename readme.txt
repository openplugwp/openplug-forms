=== OPForms ===
Contributors: openplugwp
Tags: contact form, form builder, forms
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Forms made of blocks, styled by your theme, with messages, emails and spam protection on your own site.

== Description ==

Choose a ready-made form by its picture, write who gets the messages, choose the page: done. Every word and every field can then be changed directly on the form.

= Features =

* 41 ready-made forms, chosen by their picture or found by a word: contact, quote, booking, order from a list, gift card, event, membership with signature, survey, complaint, job application and more. Choose one, write who gets the messages and which page it goes on, and it works.
* The form as visitors see it, beside the one you are changing, on a computer or on a phone. Then a real test in one click that also shows you the email that arrived.
* With an AI connected to WordPress (7.0 and later), say what form you need and it is made. It can also write the first version of an answer.
* Change the form directly on the form: click and write, drag, paste a list of choices.
* Forms in steps, with a progress bar, Back and Next: add “New step” between the fields. Or one question at a time, with a switch. If you like, what people write stays in their browser until they send it.
* Prices on the choices, and a total that changes while people choose. It is worked out again on your site when the form arrives.
* Stars, a full address, a signature with a finger or the mouse (or typed), and up to 10 files in one field, with their pictures.
* Answer from the message itself: the answer leaves by email and stays there. With private notes, a star, and what is still to answer.
* Send the answers elsewhere too, if you want: another program (webhook), a team chat, or your newsletter in Mailchimp or Brevo, only for who ticks its consent. In the background, and tried again if it does not work.
* Copies the forms you made with the other plugins people use most, as drafts to look at.
* Text, email, phone, long text, menus, choices, consent, number, date, time, web address, file and hidden fields.
* Fields that show only after a certain answer.
* Fields next to each other, or in columns and groups, like any other block.
* The right person for each message: if the subject is Repairs, write to the workshop. The visitor can read a different answer too.
* Tidy emails with the logo of your site, and an automatic answer to the visitor.
* Colors, fonts and buttons of your theme, or your own: each part has its style controls where the form is on a page.
* Messages in the dashboard, with search, filter by form and a spreadsheet to download. New ones are counted in the menu.
* If an email does not leave, you are told, the message says why, and it can be sent again.
* A message sent twice by mistake, with a double click or a bad connection, arrives once.
* Works without JavaScript, where what was typed is still there after a mistake, and with page caches, also when they show a form as it was before you changed it.
* Messages can be deleted automatically after some days, and are part of the WordPress tools to export and erase personal data.

= Spam =

A hidden field, a timer, a limit for each connection, a limit of links and the blocked words of WordPress. Nothing is sent to other services.

The automatic answer cannot be used to disturb other people: each address gets at most 3 in an hour, the whole site sends at most 100, and the links visitors write do not open.

What looks like spam is not thrown away: it waits 30 days in Messages, Spam, without attached files. If a real message ends up there, one click brings it back and sends you its email.

= Who receives the messages =

The addresses are only those you write in the form: nothing a visitor sends can add one, or change it.

= Files =

Kept with random names in a folder closed to visitors, and deleted with the message. On Nginx the folder cannot be closed by the plugin: only the random names protect the files.

= What it leaves out =

* Payments: the total is what people see and you receive, not a charge.

= For developers =

* `openplug_forms_received` fires when a form is received.
* `openplug_forms_value` filters or refuses the value of a field.
* `openplug_forms_spam` decides whether a message is spam.
* `openplug_forms_mail` filters the notification, as plain text. If you change its text, the email leaves as plain text only.
* `openplug_forms_answers` changes how many automatic answers the site sends in an hour.
* `openplug_forms_ip` gives the address of the visitor, for sites behind a proxy that does not pass it on.
* `openplug_forms_file_types` filters the files people can send.
* `openplug_forms_blocks` filters the blocks offered in the editor of a form, besides its fields.
* In the browser, the event `openplug-forms:sent` helps count conversions.

== Frequently Asked Questions ==

= I don't receive the messages =

They are in OpenPlugWP, Forms even when email does not work. Open the form there and choose “Send a test”: it says whether the email left, and why not. Web servers often have trouble sending email: use a plugin that sends it through your mailbox, such as OPMail.

= Can the subject contain what people wrote? =

Yes. Use the name of a field in braces, such as {name}.

= How do I send each subject to a different person? =

If you start from “Contact with a subject”, write the address next to each subject. In any other form with a menu or a list of choices, open the form in OpenPlugWP, Forms and look for “Who gets the messages”: there, a button leads to the rules. If the subject is Repairs, write to workshop@example.com. Every other message goes to the address of the form.

= What do the emails look like? =

They have the logo of the site and the answers in a table. The plain text is inside too. If you prefer only that, turn off “Tidy emails” in Forms, Settings.

= I changed a form, but visitors still see the old one =

A page cache is showing a copy of the page: clear it. In the meantime nothing is lost: what people write in the old form arrives too, also in fields you have removed or renamed.

= Who can read the messages? =

Who can edit the pages of other people: administrators, editors and, in a shop, its managers.

== External services ==

None, unless you choose them in a form:

* The address you write as webhook or team chat receives the answers you chose, each time a form is sent.
* Mailchimp (api.mailchimp.com) receives the email address and the name of who ticks the consent to the newsletter. [Terms](https://mailchimp.com/legal/terms/), [privacy](https://www.intuit.com/privacy/statement/).
* Brevo (api.brevo.com) receives the same. [Terms](https://www.brevo.com/legal/termsofuse/), [privacy](https://www.brevo.com/legal/privacypolicy/).

If you connect an AI to WordPress in Settings, Connectors, its provider receives what you write in “Say what you need” and, when you press “Suggest an answer”, what the visitor wrote in that message, without the fields for name, email, phone, address, files and signature. Its terms are those you accepted when you connected it.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.
