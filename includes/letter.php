<?php
/**
 * How the emails look: the logo of the site, a title and a tidy table. The same words travel as plain text too.
 *
 * Everything a visitor wrote is escaped here. Tables and styles inside the tags, because mail programs read nothing else.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/** Pictures every mail program shows. SVG and WebP stay invisible in many. */
const MAIL_PICTURES = array( 'image/png', 'image/jpeg', 'image/gif' );

/**
 * What to say of the chosen logo when mail programs cannot show it.
 *
 * @return string Empty if there is nothing to say.
 */
function logo_problem() {
	$id = (int) settings()->get( 'logo' );
	if ( ! $id || in_array( get_post_mime_type( $id ), MAIL_PICTURES, true ) ) {
		return '';
	}
	if ( ! wp_attachment_is_image( $id ) && 'image/svg+xml' !== get_post_mime_type( $id ) ) {
		return __( 'This picture is not in the Media Library any more: choose another one.', 'openplug-forms' );
	}
	return __( 'Many mail programs cannot show this picture, so the emails leave without it. Choose a PNG or JPG.', 'openplug-forms' );
}

/**
 * Address of the logo: the one of the settings, the one of the theme, or the icon of the site.
 *
 * @param bool $chosen Whether the one of the settings counts.
 * @return string Empty if there is none that a mail program can show.
 */
function logo_url( $chosen = true ) {
	foreach ( array( $chosen ? (int) settings()->get( 'logo' ) : 0, (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ) ) as $id ) {
		if ( $id && in_array( get_post_mime_type( $id ), MAIL_PICTURES, true ) ) {
			$image = wp_get_attachment_image_src( $id, 'medium' );
			if ( $image ) {
				return $image[0];
			}
		}
	}
	return '';
}

/**
 * Value of a field for the email, with what can be opened as a link.
 *
 * @param array $row   Field.
 * @param bool  $links Whether what visitors wrote may open.
 * @return string HTML.
 */
function row_html( array $row, $links ) {
	$text = row_text( $row );
	$html = nl2br( esc_html( $text ) );
	$url  = '';
	if ( $links && 'email' === $row['type'] ) {
		$url = 'mailto:' . $text;
	} elseif ( $links && 'tel' === $row['type'] ) {
		$url = 'tel:' . preg_replace( '/[^\d+]/', '', $text );
	} elseif ( $links && 'url' === $row['type'] ) {
		$url = $text;
	}
	$url = '' === $url ? '' : esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) );
	return '' === $url ? $html : '<a href="' . $url . '" style="color:#1d4ed8">' . $html . '</a>';
}

/**
 * The answers as a table.
 *
 * @param array[] $rows  Fields.
 * @param bool    $links Whether what visitors wrote may open.
 * @return string HTML.
 */
function rows_html( array $rows, $links ) {
	$html = '';
	foreach ( $rows as $row ) {
		if ( '' !== row_text( $row ) ) {
			$html .= '<tr><td style="padding:14px 0;border-top:1px solid #e2e4e7;font-size:16px;line-height:1.5;color:#1e1e1e;word-break:break-word"><span style="font-size:13px;color:#646970">' . esc_html( $row['label'] ) . '</span><br>' . row_html( $row, $links ) . '</td></tr>';
		}
	}
	return '' === $html ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;border-bottom:1px solid #e2e4e7">' . $html . '</table>';
}

/**
 * Puts a text in the frame of our emails.
 *
 * @param string  $title   Title, plain text.
 * @param string  $html    What goes inside, already escaped.
 * @param array[] $buttons Each with text and address.
 * @param string  $foot    Small text at the end, already escaped.
 * @return string HTML.
 */
function letter( $title, $html, array $buttons = array(), $foot = '' ) {
	$logo = logo_url();
	$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	$top  = '' !== $logo // The preview in the settings writes the same: see admin.js.
		? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $site ) . '" style="display:block;width:auto;height:auto;max-width:200px;max-height:64px;border:0">'
		: '<strong style="font-size:18px;color:#1e1e1e">' . esc_html( $site ) . '</strong>';
	$more = '';
	foreach ( $buttons as $place => $button ) {
		$more .= '<a href="' . esc_url( $button[1], array( 'http', 'https', 'mailto' ) ) . '" style="display:inline-block;margin:0 8px 8px 0;padding:10px 18px;border:1px solid #1e1e1e;border-radius:4px;text-decoration:none;font-size:15px;' . ( $place ? 'background:#ffffff;color:#1e1e1e' : 'background:#1e1e1e;color:#ffffff' ) . '">' . esc_html( $button[0] ) . '</a>';
	}
	return '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#f6f7f7"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;background:#f6f7f7"><tr><td align="center" style="padding:24px 12px">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #e2e4e7;border-radius:8px;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;text-align:' . ( is_rtl() ? 'right' : 'left' ) . '"><tr><td style="padding:28px 28px 0">' . $top . '</td></tr>'
		. '<tr><td style="padding:24px 28px 28px">'
		. ( '' === $title ? '' : '<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3;font-weight:600;color:#1e1e1e">' . esc_html( $title ) . '</h1>' )
		. $html . ( '' === $more ? '' : '<p style="margin:24px 0 0">' . $more . '</p>' ) . '</td></tr></table>'
		. ( '' === $foot ? '' : '<p style="max-width:600px;margin:16px auto 0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:1.5;color:#646970">' . $foot . '</p>' )
		. '</td></tr></table></body></html>';
}

/**
 * The notification, for the people of the site.
 *
 * @param \WP_Post $form  Form.
 * @param array[]  $rows  Fields.
 * @param string   $page  Page with the form.
 * @param int      $entry Entry ID, 0 if it is not kept.
 * @param string   $first A line before everything else, plain text.
 * @return string HTML.
 */
function notification_letter( $form, array $rows, $page, $entry, $first = '' ) {
	$visitor = visitor_email( $rows );
	$buttons = array();
	if ( '' !== $visitor ) {
		$buttons[] = array( __( 'Answer', 'openplug-forms' ), 'mailto:' . $visitor );
	}
	if ( $entry ) {
		$buttons[] = array( __( 'Open it on the site', 'openplug-forms' ), message_url( $entry ) );
	}
	/* translators: %s: address of a page. */
	$foot = '' === $page ? '' : sprintf( esc_html__( 'Written on %s', 'openplug-forms' ), '<a href="' . esc_url( $page ) . '" style="color:#646970">' . esc_html( $page ) . '</a>' );
	$note = '' === $first ? '' : '<p style="margin:0 0 20px;padding:12px 14px;border-radius:4px;background:#fdf1d8;font-size:15px;line-height:1.5;color:#1e1e1e">' . esc_html( $first ) . '</p>';
	return letter( '' !== $form->post_title ? $form->post_title : __( 'New message', 'openplug-forms' ), $note . rows_html( $rows, true ), $buttons, $foot );
}

/**
 * The automatic answer, for the visitor. Links come only from who wrote the text in the form.
 *
 * @param \WP_Post $form Form.
 * @param string   $text Text of the answer, with the words in braces.
 * @param array[]  $rows Fields, already without links.
 * @return string HTML.
 */
function answer_letter( $form, $text, array $rows ) {
	$values = fill_values( $rows, $form );
	$words  = array( '{all}' => '</p>' . rows_html( $rows, false ) . '<p style="margin:16px 0 0">' );
	foreach ( $values as $word => $value ) {
		$words[ $word ] = nl2br( esc_html( $value ) );
	}
	// make_clickable() ends an address at the first brace: meanwhile each word is a mark made of letters.
	$marks = array();
	$text  = (string) preg_replace_callback(
		'/\{[^{}\s]+\}/',
		function ( $found ) use ( &$marks ) {
			$mark           = 'opforms' . count( $marks ) . 'word';
			$marks[ $mark ] = $found[0];
			return $mark;
		},
		$text
	);
	$html = make_clickable( nl2br( esc_html( $text ) ) );
	$html = (string) preg_replace_callback(
		'~<a href="([^"]*)"([^>]*)>(.*?)</a>~s',
		function ( $link ) use ( $marks, $values ) {
			if ( ! preg_match( '/opforms\d+word/', $link[1] ) ) {
				return $link[0];
			}
			$parts = array();
			foreach ( $marks as $mark => $word ) {
				if ( '{all}' === $word && false !== strpos( $link[1], $mark ) ) {
					return $link[3];
				}
				$parts[ $mark ] = rawurlencode( isset( $values[ $word ] ) ? $values[ $word ] : $word );
			}
			// The site is chosen by who wrote the text, never by a visitor.
			return preg_match( '~^https?://[^/?#]*opforms\d+word~i', $link[1] ) || ! preg_match( '~^https?://~i', $link[1] ) ? $link[3] : '<a href="' . esc_url( strtr( $link[1], $parts ) ) . '"' . $link[2] . '>' . $link[3] . '</a>';
		},
		$html
	);
	foreach ( $marks as $mark => $word ) {
		$marks[ $mark ] = isset( $words[ $word ] ) ? $words[ $word ] : esc_html( $word );
	}
	$html = strtr( $html, $marks );
	return letter( '', '<div style="font-size:16px;line-height:1.6;color:#1e1e1e"><p style="margin:0 0 16px">' . $html . '</p></div>' );
}
