<?php
/**
 * Ready-made forms to start from, and the picture of a form.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\register_patterns' );

/**
 * Subjects the ready-made forms are divided into.
 *
 * @return array
 */
function ready_groups() {
	return array(
		'write'  => __( 'People write to you', 'openplug-forms' ),
		'book'   => __( 'Bookings and orders', 'openplug-forms' ),
		'event'  => __( 'Events and courses', 'openplug-forms' ),
		'think'  => __( 'What people think', 'openplug-forms' ),
		'help'   => __( 'Help after a sale', 'openplug-forms' ),
		'people' => __( 'Work, documents and privacy', 'openplug-forms' ),
	);
}

/**
 * The forms, by name.
 *
 * @return array[] Each with group, icon, title, text (when to use it), fields, button and thanks.
 */
function ready_forms() {
	static $forms = array();
	$locale       = determine_locale();
	if ( isset( $forms[ $locale ] ) ) {
		return $forms[ $locale ];
	}
	$half    = array( 'half' => true );
	$needed  = array( 'required' => true );
	$field   = function ( $type, $name, $label, $more = array() ) {
		return array( 'type' => $type, 'label' => $label, 'name' => $name ) + $more;
	};
	$choices = function ( ...$options ) {
		return array( 'options' => implode( "\n", $options ) );
	};
	$name    = $field( 'text', 'name', __( 'Name', 'openplug-forms' ), $needed + array( 'autocomplete' => 'name' ) );
	$email   = $field( 'email', 'email', __( 'Email', 'openplug-forms' ), $needed );
	$phone   = $field( 'tel', 'phone', __( 'Phone', 'openplug-forms' ) );
	$notes   = $field( 'textarea', 'notes', __( 'Notes', 'openplug-forms' ) );
	$address = $field( 'text', 'address', __( 'Address', 'openplug-forms' ), array( 'autocomplete' => 'street-address' ) );
	$policy  = get_privacy_policy_url();
	$consent = $field(
		'checkbox',
		'privacy',
		/* translators: %s: link to the privacy policy. */
		sprintf( __( 'I have read the %s', 'openplug-forms' ), $policy ? '<a href="' . esc_url( $policy ) . '">' . esc_html__( 'privacy policy', 'openplug-forms' ) . '</a>' : __( 'privacy policy', 'openplug-forms' ) ),
		$needed
	);
	$yes     = __( 'Yes', 'openplug-forms' );
	$no      = __( 'No', 'openplug-forms' );
	$grade   = $choices( __( 'Very good', 'openplug-forms' ), __( 'Good', 'openplug-forms' ), __( 'So so', 'openplug-forms' ), __( 'Bad', 'openplug-forms' ) );
	$request = __( 'Thank you. This is a request: it is certain when you hear from us.', 'openplug-forms' );

	$all = array(
		// People write to you.
		'contact'     => array(
			'write',
			'email-alt',
			__( 'Contact', 'openplug-forms' ),
			__( 'Name, email and a message.', 'openplug-forms' ),
			array( $name + $half, $email + $half, $field( 'textarea', 'message', __( 'Message', 'openplug-forms' ), $needed ), $consent ),
			__( 'Send', 'openplug-forms' ),
			__( 'Thank you. We have your message and will answer you.', 'openplug-forms' ),
		),
		'subject'     => array(
			'write',
			'randomize',
			__( 'Contact with a subject', 'openplug-forms' ),
			__( 'When different people answer: each subject can go to its own address.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'select', 'subject', __( 'Subject', 'openplug-forms' ), $needed + $choices( __( 'Information', 'openplug-forms' ), __( 'Quotes', 'openplug-forms' ), __( 'Repairs', 'openplug-forms' ), __( 'Invoices', 'openplug-forms' ) ) ),
				$field( 'textarea', 'message', __( 'Message', 'openplug-forms' ), $needed ),
				$consent,
			),
			__( 'Send', 'openplug-forms' ),
			__( 'Thank you. We have your message and will answer you.', 'openplug-forms' ),
		),
		'quote'       => array(
			'write',
			'calculator',
			__( 'Quote request', 'openplug-forms' ),
			__( 'What they need, with a drawing or a photo.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone + $half,
				$field( 'text', 'company', __( 'Company', 'openplug-forms' ), array( 'autocomplete' => 'organization' ) + $half ),
				$field( 'textarea', 'message', __( 'What do you need?', 'openplug-forms' ), $needed ),
				$field( 'file', 'file', __( 'Drawing or photo', 'openplug-forms' ) ),
				$field( 'radio', 'answer', __( 'How should we answer?', 'openplug-forms' ), $choices( __( 'By email', 'openplug-forms' ), __( 'By phone', 'openplug-forms' ) ) + array( 'value' => __( 'By email', 'openplug-forms' ) ) ),
				$field( 'text', 'call', __( 'When can we call you?', 'openplug-forms' ), array( 'showIf' => 'answer', 'showIs' => __( 'By phone', 'openplug-forms' ) ) ),
				$consent,
			),
			__( 'Ask for a quote', 'openplug-forms' ),
			__( 'Thank you. We have your request and will answer you with a quote.', 'openplug-forms' ),
		),
		'call'        => array(
			'write',
			'phone',
			__( 'Call me back', 'openplug-forms' ),
			__( 'A number and the best time to call. Nothing else.', 'openplug-forms' ),
			array(
				$name,
				$needed + $phone,
				$field( 'radio', 'when', __( 'Best time', 'openplug-forms' ), $choices( __( 'Morning', 'openplug-forms' ), __( 'Afternoon', 'openplug-forms' ), __( 'Evening', 'openplug-forms' ) ) ),
				$consent,
			),
			__( 'Call me', 'openplug-forms' ),
			__( 'Thank you. We will call you.', 'openplug-forms' ),
		),
		// Bookings and orders.
		'booking'     => array(
			'book',
			'food',
			__( 'Table booking', 'openplug-forms' ),
			__( 'Day, time and how many people.', 'openplug-forms' ),
			array(
				$name + $half,
				$needed + $phone + $half,
				$email,
				$field( 'date', 'date', __( 'Date', 'openplug-forms' ), $needed + $half ),
				$field( 'time', 'time', __( 'Time', 'openplug-forms' ), $needed + $half ),
				$field( 'number', 'people', __( 'How many people?', 'openplug-forms' ), $needed + $half + array( 'min' => '1' ) ),
				$field( 'textarea', 'notes', __( 'Allergies or requests', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Ask to book', 'openplug-forms' ),
			$request,
		),
		'appointment' => array(
			'book',
			'calendar-alt',
			__( 'Appointment', 'openplug-forms' ),
			__( 'What for, which day and which part of it.', 'openplug-forms' ),
			array(
				$name + $half,
				$needed + $phone + $half,
				$email,
				$field( 'select', 'service', __( 'What is it for?', 'openplug-forms' ), $choices( __( 'First visit', 'openplug-forms' ), __( 'Check-up', 'openplug-forms' ), __( 'Something else', 'openplug-forms' ) ) ),
				$field( 'date', 'date', __( 'Day you prefer', 'openplug-forms' ), $needed + $half ),
				$field( 'select', 'part', __( 'Part of the day', 'openplug-forms' ), $half + $choices( __( 'Morning', 'openplug-forms' ), __( 'Afternoon', 'openplug-forms' ) ) ),
				$notes,
				$consent,
			),
			__( 'Ask for an appointment', 'openplug-forms' ),
			$request,
		),
		'room'        => array(
			'book',
			'admin-home',
			__( 'Room request', 'openplug-forms' ),
			__( 'Arrival, departure, adults and children.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'date', 'arrival', __( 'Arrival', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'departure', __( 'Departure', 'openplug-forms' ), $needed + $half ),
				$field( 'number', 'adults', __( 'Adults', 'openplug-forms' ), $needed + $half + array( 'min' => '1', 'value' => '2' ) ),
				$field( 'number', 'children', __( 'Children', 'openplug-forms' ), $half + array( 'min' => '0' ) ),
				$notes,
				$consent,
			),
			__( 'Ask for a room', 'openplug-forms' ),
			$request,
		),
		'rental'      => array(
			'book',
			'car',
			__( 'Rental request', 'openplug-forms' ),
			__( 'What to rent, from when to when.', 'openplug-forms' ),
			array(
				$name + $half,
				$needed + $phone + $half,
				$email,
				$field( 'text', 'item', __( 'What would you like to rent?', 'openplug-forms' ), $needed ),
				$field( 'date', 'from', __( 'From', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'until', __( 'Until', 'openplug-forms' ), $needed + $half ),
				$notes,
				$consent,
			),
			__( 'Ask if it is free', 'openplug-forms' ),
			$request,
		),
		'order'       => array(
			'book',
			'cart',
			__( 'Order request', 'openplug-forms' ),
			__( 'A simple order, without a shop and without payment.', 'openplug-forms' ),
			array(
				$name + $half,
				$needed + $phone + $half,
				$email,
				$field( 'textarea', 'order', __( 'What would you like, and how many?', 'openplug-forms' ), $needed ),
				$field( 'radio', 'delivery', __( 'How do you want it?', 'openplug-forms' ), $needed + $choices( __( 'I pick it up', 'openplug-forms' ), __( 'Delivery', 'openplug-forms' ) ) ),
				$needed + $address + array( 'showIf' => 'delivery', 'showIs' => __( 'Delivery', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Send the order', 'openplug-forms' ),
			__( 'Thank you. We have your order and will confirm it.', 'openplug-forms' ),
		),
		// Events and courses.
		'event'       => array(
			'event',
			'tickets-alt',
			__( 'Event sign-up', 'openplug-forms' ),
			__( 'Who comes, and how many seats.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'number', 'seats', __( 'Seats', 'openplug-forms' ), $needed + $half + array( 'min' => '1', 'value' => '1' ) ),
				$phone + $half,
				$notes,
				$consent,
			),
			__( 'Sign up', 'openplug-forms' ),
			__( 'Thank you. We have your sign-up.', 'openplug-forms' ),
		),
		'rsvp'        => array(
			'event',
			'buddicons-community',
			__( 'Answer to an invitation', 'openplug-forms' ),
			__( 'Will you come? How many? What do you eat?', 'openplug-forms' ),
			array(
				$name,
				$field( 'radio', 'coming', __( 'Will you come?', 'openplug-forms' ), $needed + $choices( $yes, $no ) ),
				$field( 'number', 'people', __( 'How many are you?', 'openplug-forms' ), array( 'min' => '1', 'showIf' => 'coming', 'showIs' => $yes ) ),
				$field( 'text', 'food', __( 'Food you do not eat', 'openplug-forms' ), array( 'showIf' => 'coming', 'showIs' => $yes ) ),
				$field( 'textarea', 'message', __( 'A message', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Answer', 'openplug-forms' ),
			__( 'Thank you for your answer.', 'openplug-forms' ),
		),
		'course'      => array(
			'event',
			'welcome-learn-more',
			__( 'Course enrolment', 'openplug-forms' ),
			__( 'Which course, which level, who takes part.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone + $half,
				$field( 'date', 'birth', __( 'Date of birth', 'openplug-forms' ), $half ),
				$field( 'select', 'course', __( 'Course', 'openplug-forms' ), $needed + $half + $choices( __( 'Monday evening', 'openplug-forms' ), __( 'Saturday morning', 'openplug-forms' ) ) ),
				$field( 'select', 'level', __( 'Level', 'openplug-forms' ), $half + $choices( __( 'Beginner', 'openplug-forms' ), __( 'Intermediate', 'openplug-forms' ), __( 'Advanced', 'openplug-forms' ) ) ),
				$notes,
				$consent,
			),
			__( 'Enrol', 'openplug-forms' ),
			$request,
		),
		'newsletter'  => array(
			'event',
			'megaphone',
			__( 'Newsletter sign-up', 'openplug-forms' ),
			__( 'Collects the addresses, with their consent. You send the newsletter.', 'openplug-forms' ),
			array(
				array( 'name' => 'name', 'required' => false ) + $name,
				$email,
				$field( 'checkbox', 'news', __( 'Send me news by email. I can stop them when I want.', 'openplug-forms' ), $needed ),
				$consent,
			),
			__( 'Keep me posted', 'openplug-forms' ),
			__( 'Thank you. You are on the list.', 'openplug-forms' ),
		),
		// What people think.
		'feedback'    => array(
			'think',
			'smiley',
			__( 'Quick opinion', 'openplug-forms' ),
			__( 'How was it, and what could be better. No name needed.', 'openplug-forms' ),
			array(
				$field( 'radio', 'grade', __( 'How was it?', 'openplug-forms' ), $needed + $grade ),
				$field( 'textarea', 'better', __( 'What could be better?', 'openplug-forms' ) ),
				array( 'required' => false, 'help' => __( 'Only if you would like an answer.', 'openplug-forms' ) ) + $email,
				$consent,
			),
			__( 'Send my opinion', 'openplug-forms' ),
			__( 'Thank you. It helps us a lot.', 'openplug-forms' ),
		),
		'survey'      => array(
			'think',
			'chart-bar',
			__( 'Customer survey', 'openplug-forms' ),
			__( 'A few questions for who bought from you.', 'openplug-forms' ),
			array(
				$field( 'radio', 'product', __( 'What you bought', 'openplug-forms' ), $needed + $half + $grade ),
				$field( 'radio', 'service', __( 'How we treated you', 'openplug-forms' ), $needed + $half + $grade ),
				$field( 'checkboxes', 'found', __( 'How did you find us?', 'openplug-forms' ), $choices( __( 'Friends', 'openplug-forms' ), __( 'Search engine', 'openplug-forms' ), __( 'Social networks', 'openplug-forms' ), __( 'I walked by', 'openplug-forms' ) ) ),
				$field( 'radio', 'again', __( 'Would you come back?', 'openplug-forms' ), $choices( $yes, __( 'Maybe', 'openplug-forms' ), $no ) ),
				$field( 'textarea', 'message', __( 'Anything else?', 'openplug-forms' ) ),
			),
			__( 'Send the answers', 'openplug-forms' ),
			__( 'Thank you for your time.', 'openplug-forms' ),
		),
		'review'      => array(
			'think',
			'format-quote',
			__( 'Review of a customer', 'openplug-forms' ),
			__( 'Words you can publish, with permission and a photo.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'textarea', 'review', __( 'How was it with us?', 'openplug-forms' ), $needed ),
				$field( 'file', 'photo', __( 'A photo', 'openplug-forms' ) ),
				$field( 'checkbox', 'publish', __( 'You can publish my words with my name', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Send my review', 'openplug-forms' ),
			__( 'Thank you for your words.', 'openplug-forms' ),
		),
		// Help after a sale.
		'support'     => array(
			'help',
			'sos',
			__( 'Help request', 'openplug-forms' ),
			__( 'What does not work, how urgent it is, a picture of it.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'product', __( 'What is it about?', 'openplug-forms' ), $needed ),
				$field( 'radio', 'urgent', __( 'How urgent is it?', 'openplug-forms' ), $choices( __( 'I cannot go on', 'openplug-forms' ), __( 'It can wait some days', 'openplug-forms' ) ) ),
				$field( 'textarea', 'message', __( 'What happens?', 'openplug-forms' ), $needed ),
				$field( 'file', 'file', __( 'A picture of it', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Ask for help', 'openplug-forms' ),
			__( 'Thank you. We have your request and will answer you.', 'openplug-forms' ),
		),
		'repair'      => array(
			'help',
			'admin-tools',
			__( 'Repair at home', 'openplug-forms' ),
			__( 'The fault, the address and when somebody is there.', 'openplug-forms' ),
			array(
				$name + $half,
				$needed + $phone + $half,
				$needed + $address,
				$field( 'textarea', 'fault', __( 'What is broken?', 'openplug-forms' ), $needed ),
				$field( 'file', 'photo', __( 'A photo', 'openplug-forms' ) ),
				$field( 'checkboxes', 'home', __( 'When is somebody at home?', 'openplug-forms' ), $choices( __( 'Morning', 'openplug-forms' ), __( 'Afternoon', 'openplug-forms' ), __( 'Evening', 'openplug-forms' ) ) ),
				$consent,
			),
			__( 'Ask for a repair', 'openplug-forms' ),
			__( 'Thank you. We will call you to agree on a day.', 'openplug-forms' ),
		),
		'return'      => array(
			'help',
			'undo',
			__( 'Return of a product', 'openplug-forms' ),
			__( 'Order number, reason, refund or exchange.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'order', __( 'Order number', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'received', __( 'Received on', 'openplug-forms' ), $half ),
				$field( 'select', 'reason', __( 'Reason', 'openplug-forms' ), $choices( __( 'Wrong size', 'openplug-forms' ), __( 'It is damaged', 'openplug-forms' ), __( 'It is not what I expected', 'openplug-forms' ), __( 'I changed my mind', 'openplug-forms' ) ) ),
				$field( 'radio', 'instead', __( 'What would you like?', 'openplug-forms' ), $choices( __( 'My money back', 'openplug-forms' ), __( 'Another one', 'openplug-forms' ) ) ),
				$notes,
				$consent,
			),
			__( 'Ask for the return', 'openplug-forms' ),
			__( 'Thank you. We will write to you how to send it back.', 'openplug-forms' ),
		),
		// Work and privacy.
		'job'         => array(
			'people',
			'id',
			__( 'Job application', 'openplug-forms' ),
			__( 'Position, CV and a few words.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone + $half,
				$field( 'text', 'position', __( 'Position', 'openplug-forms' ), $half ),
				$field( 'file', 'cv', __( 'CV', 'openplug-forms' ), $needed ),
				$field( 'textarea', 'about', __( 'Tell us about you', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Apply', 'openplug-forms' ),
			__( 'Thank you. We have your application.', 'openplug-forms' ),
		),
		'data'        => array(
			'people',
			'privacy',
			__( 'Personal data request', 'openplug-forms' ),
			__( 'For who asks to see, correct or delete their data.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'radio', 'request', __( 'What would you like?', 'openplug-forms' ), $needed + $choices( __( 'See my data', 'openplug-forms' ), __( 'Correct my data', 'openplug-forms' ), __( 'Delete my data', 'openplug-forms' ) ) ),
				$field( 'textarea', 'details', __( 'Details', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Send the request', 'openplug-forms' ),
			__( 'Thank you. We have your request and will answer you.', 'openplug-forms' ),
		),
		// In the page they stand with those of their group.
		'visit'       => array(
			'write',
			'location',
			__( 'Ask for a visit', 'openplug-forms' ),
			__( 'To see a house, a room or a place before deciding.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone + $half,
				$field( 'text', 'place', __( 'What would you like to see?', 'openplug-forms' ), $needed + $half ),
				$field( 'checkboxes', 'when', __( 'When could you come?', 'openplug-forms' ), $choices( __( 'Weekday mornings', 'openplug-forms' ), __( 'Weekday afternoons', 'openplug-forms' ), __( 'Saturday', 'openplug-forms' ) ) ),
				$notes,
				$consent,
			),
			__( 'Ask for a visit', 'openplug-forms' ),
			__( 'Thank you. We will write to you to agree on a day.', 'openplug-forms' ),
		),
		'partner'     => array(
			'write',
			'groups',
			__( 'Work together', 'openplug-forms' ),
			__( 'For companies, shops and press with something to propose.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'company', __( 'Company', 'openplug-forms' ), $needed + array( 'autocomplete' => 'organization' ) + $half ),
				$field( 'url', 'website', __( 'Website', 'openplug-forms' ), $half ),
				$field( 'select', 'kind', __( 'What is it about?', 'openplug-forms' ), $needed + $choices( __( 'Sell your products', 'openplug-forms' ), __( 'Supply something to you', 'openplug-forms' ), __( 'Press', 'openplug-forms' ), __( 'Something else', 'openplug-forms' ) ) ),
				$field( 'textarea', 'message', __( 'Your proposal', 'openplug-forms' ), $needed ),
				$field( 'file', 'file', __( 'A presentation', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Send the proposal', 'openplug-forms' ),
			__( 'Thank you. We read every proposal, and answer if it is for us.', 'openplug-forms' ),
		),
		'idea'        => array(
			'write',
			'lightbulb',
			__( 'Box for ideas', 'openplug-forms' ),
			__( 'An idea in two lines, with or without a name.', 'openplug-forms' ),
			array(
				$field( 'textarea', 'idea', __( 'Your idea', 'openplug-forms' ), $needed ),
				$field( 'textarea', 'why', __( 'What would get better?', 'openplug-forms' ) ),
				array( 'required' => false ) + $name + $half,
				array( 'required' => false, 'help' => __( 'Only if you would like an answer.', 'openplug-forms' ) ) + $email + $half,
				$consent,
			),
			__( 'Send the idea', 'openplug-forms' ),
			__( 'Thank you. We read all of them.', 'openplug-forms' ),
		),
		'party'       => array(
			'book',
			'buddicons-community',
			__( 'Party or event quote', 'openplug-forms' ),
			__( 'How many guests, which day, what they need and how much they want to spend.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone + $half,
				$field( 'select', 'kind', __( 'What do you celebrate?', 'openplug-forms' ), $half + $choices( __( 'Wedding', 'openplug-forms' ), __( 'Birthday', 'openplug-forms' ), __( 'Company event', 'openplug-forms' ), __( 'Something else', 'openplug-forms' ) ) ),
				$field( 'date', 'date', __( 'Date', 'openplug-forms' ), $needed + $half ),
				$field( 'number', 'guests', __( 'Guests', 'openplug-forms' ), $needed + $half + array( 'min' => '1' ) ),
				$field( 'checkboxes', 'needs', __( 'What do you need?', 'openplug-forms' ), $choices( __( 'The place', 'openplug-forms' ), __( 'Food', 'openplug-forms' ), __( 'Drinks', 'openplug-forms' ), __( 'Music', 'openplug-forms' ), __( 'Rooms for the night', 'openplug-forms' ) ) ),
				$field( 'select', 'budget', __( 'How much would you like to spend?', 'openplug-forms' ), $choices( __( 'I do not know yet', 'openplug-forms' ), __( 'Up to 1,000', 'openplug-forms' ), __( 'From 1,000 to 5,000', 'openplug-forms' ), __( 'More than 5,000', 'openplug-forms' ) ) ),
				$notes,
				$consent,
			),
			__( 'Ask for a quote', 'openplug-forms' ),
			__( 'Thank you. We look at the day you chose and send you a quote.', 'openplug-forms' ),
		),
		'group'       => array(
			'book',
			'groups',
			__( 'Group or school visit', 'openplug-forms' ),
			__( 'How many people, their age, and who comes with them.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$needed + $phone + $half,
				$field( 'text', 'school', __( 'School or group', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'date', __( 'Day you prefer', 'openplug-forms' ), $needed + $half ),
				$field( 'time', 'time', __( 'Time', 'openplug-forms' ), $half ),
				$field( 'number', 'people', __( 'How many people?', 'openplug-forms' ), $needed + $half + array( 'min' => '1' ) ),
				$field( 'text', 'age', __( 'Their age', 'openplug-forms' ), $half ),
				$field( 'textarea', 'needs', __( 'Does somebody need help to move, see or hear?', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Ask for a visit', 'openplug-forms' ),
			$request,
		),
		'waiting'     => array(
			'book',
			'clock',
			__( 'Waiting list', 'openplug-forms' ),
			__( 'For what is full or sold out: you write to them when it is back.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'item', __( 'What are you waiting for?', 'openplug-forms' ), $needed ),
				$field( 'number', 'people', __( 'How many?', 'openplug-forms' ), $half + array( 'min' => '1', 'value' => '1' ) ),
				$phone + $half,
				$consent,
			),
			__( 'Tell me when it is free', 'openplug-forms' ),
			__( 'Thank you. We will write to you as soon as it is free.', 'openplug-forms' ),
		),
		'member'      => array(
			'event',
			'id-alt',
			__( 'Become a member', 'openplug-forms' ),
			__( 'For clubs and associations: details, kind of membership and signature.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$needed + $phone + $half,
				$field( 'date', 'birth', __( 'Date of birth', 'openplug-forms' ), $needed + $half ),
				$field( 'address', 'address', __( 'Address', 'openplug-forms' ), $needed ),
				$field( 'radio', 'kind', __( 'Membership', 'openplug-forms' ), $needed + $choices( __( 'Ordinary', 'openplug-forms' ), __( 'Family', 'openplug-forms' ), __( 'Supporter', 'openplug-forms' ) ) ),
				$field( 'checkbox', 'rules', __( 'I have read the rules of the association and accept them', 'openplug-forms' ), $needed ),
				$field( 'signature', 'signature', __( 'Signature', 'openplug-forms' ), $needed ),
				$consent,
			),
			__( 'Ask to join', 'openplug-forms' ),
			__( 'Thank you. We have your request and will tell you when you are a member.', 'openplug-forms' ),
		),
		'volunteer'   => array(
			'event',
			'heart',
			__( 'Volunteer', 'openplug-forms' ),
			__( 'When they are free, and what they like to do.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone,
				$field( 'checkboxes', 'days', __( 'When are you free?', 'openplug-forms' ), $choices( __( 'Weekdays', 'openplug-forms' ), __( 'Evenings', 'openplug-forms' ), __( 'Weekends', 'openplug-forms' ) ) ),
				$field( 'checkboxes', 'work', __( 'What would you like to do?', 'openplug-forms' ), $choices( __( 'Be with people', 'openplug-forms' ), __( 'Work with the hands', 'openplug-forms' ), __( 'Office work', 'openplug-forms' ), __( 'Whatever is needed', 'openplug-forms' ) ) ),
				$field( 'textarea', 'about', __( 'Tell us about you', 'openplug-forms' ) ),
				$consent,
			),
			__( 'I want to help', 'openplug-forms' ),
			__( 'Thank you. We will write to you soon.', 'openplug-forms' ),
		),
		'child'       => array(
			'event',
			'buddicons-groups',
			__( 'Activity for children', 'openplug-forms' ),
			__( 'Child, parent, allergies, who picks them up, and a signature.', 'openplug-forms' ),
			array(
				$field( 'step', '', __( 'The child', 'openplug-forms' ) ),
				$field( 'text', 'child', __( 'Name of the child', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'birth', __( 'Date of birth', 'openplug-forms' ), $needed + $half ),
				$field( 'textarea', 'health', __( 'Allergies, medicines or something we should know', 'openplug-forms' ) ),
				$field( 'step', '', __( 'The parent', 'openplug-forms' ) ),
				$name + $half,
				$email + $half,
				$needed + $phone + $half,
				$field( 'tel', 'other', __( 'Another number, if you do not answer', 'openplug-forms' ), $half ),
				$field( 'text', 'pick', __( 'Who else can pick the child up?', 'openplug-forms' ) ),
				$field( 'radio', 'photos', __( 'Can we take photos of the child?', 'openplug-forms' ), $needed + $choices( $yes, $no ) ),
				$field( 'signature', 'signature', __( 'Signature of a parent', 'openplug-forms' ), $needed ),
				$consent,
			),
			__( 'Sign the child up', 'openplug-forms' ),
			$request,
		),
		'stars'       => array(
			'think',
			'star-filled',
			__( 'Rating with stars', 'openplug-forms' ),
			__( 'Three ratings and a comment. It takes a few seconds.', 'openplug-forms' ),
			array(
				$field( 'stars', 'all', __( 'All in all', 'openplug-forms' ), $needed ),
				$field( 'stars', 'quality', __( 'Quality', 'openplug-forms' ), $half ),
				$field( 'stars', 'kindness', __( 'Kindness', 'openplug-forms' ), $half ),
				$field( 'textarea', 'message', __( 'Would you like to add something?', 'openplug-forms' ) ),
				array( 'required' => false, 'help' => __( 'Only if you would like an answer.', 'openplug-forms' ) ) + $email,
				$consent,
			),
			__( 'Send my rating', 'openplug-forms' ),
			__( 'Thank you. It helps us a lot.', 'openplug-forms' ),
		),
		'team'        => array(
			'think',
			'businessperson',
			__( 'Survey for the team', 'openplug-forms' ),
			__( 'How it is to work here. No name is asked.', 'openplug-forms' ),
			array(
				$field( 'radio', 'well', __( 'How do you feel at work?', 'openplug-forms' ), $needed + $half + $grade ),
				$field( 'radio', 'together', __( 'How do we work together?', 'openplug-forms' ), $needed + $half + $grade ),
				$field( 'checkboxes', 'better', __( 'What should get better?', 'openplug-forms' ), $choices( __( 'The hours', 'openplug-forms' ), __( 'The tools', 'openplug-forms' ), __( 'How we talk to each other', 'openplug-forms' ), __( 'The place', 'openplug-forms' ) ) ),
				$field( 'textarea', 'keep', __( 'What should stay as it is?', 'openplug-forms' ) ),
				$field( 'textarea', 'change', __( 'What would you change first?', 'openplug-forms' ) ),
			),
			__( 'Send the answers', 'openplug-forms' ),
			__( 'Thank you for your answers.', 'openplug-forms' ),
		),
		'site'        => array(
			'think',
			'laptop',
			__( 'Opinion on this site', 'openplug-forms' ),
			__( 'Did they find what they were looking for?', 'openplug-forms' ),
			array(
				$field( 'radio', 'found', __( 'Did you find what you were looking for?', 'openplug-forms' ), $needed + $choices( __( 'Yes', 'openplug-forms' ), __( 'Only a part', 'openplug-forms' ), __( 'No', 'openplug-forms' ) ) ),
				$field( 'text', 'missing', __( 'What was missing?', 'openplug-forms' ), array( 'showIf' => 'found', 'showIs' => __( 'Only a part', 'openplug-forms' ) . "\n" . $no ) ),
				$field( 'stars', 'easy', __( 'How easy was it?', 'openplug-forms' ) ),
				$field( 'textarea', 'message', __( 'Anything else?', 'openplug-forms' ) ),
			),
			__( 'Send', 'openplug-forms' ),
			__( 'Thank you. We use it to make the site better.', 'openplug-forms' ),
		),
		'complaint'   => array(
			'help',
			'warning',
			__( 'Complaint', 'openplug-forms' ),
			__( 'What went wrong and what would put it right.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'order', __( 'Order or invoice number', 'openplug-forms' ), $half ),
				$field( 'date', 'day', __( 'When did it happen?', 'openplug-forms' ), $half ),
				$field( 'textarea', 'message', __( 'What went wrong?', 'openplug-forms' ), $needed ),
				$field( 'textarea', 'solution', __( 'What would put it right?', 'openplug-forms' ) ),
				$field( 'file', 'file', __( 'Photos or documents', 'openplug-forms' ), array( 'max' => '5' ) ),
				$consent,
			),
			__( 'Send the complaint', 'openplug-forms' ),
			__( 'We are sorry. A person will read it and answer you.', 'openplug-forms' ),
		),
		'cancel'      => array(
			'help',
			'dismiss',
			__( 'End of a contract', 'openplug-forms' ),
			__( 'For who wants to end a subscription or a contract.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'text', 'contract', __( 'Customer or contract number', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'until', __( 'From which day?', 'openplug-forms' ), $half ),
				$field( 'select', 'reason', __( 'Why? You do not have to say it.', 'openplug-forms' ), $choices( __( 'It costs too much', 'openplug-forms' ), __( 'I do not use it', 'openplug-forms' ), __( 'I found something better', 'openplug-forms' ), __( 'Something else', 'openplug-forms' ) ) ),
				$field( 'textarea', 'message', __( 'Anything else?', 'openplug-forms' ) ),
				$consent,
			),
			__( 'End the contract', 'openplug-forms' ),
			__( 'We have your request. We will write to you to confirm it.', 'openplug-forms' ),
		),
		'lost'        => array(
			'help',
			'search',
			__( 'Something lost', 'openplug-forms' ),
			__( 'What it is, where and when it was lost.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$phone,
				$field( 'text', 'item', __( 'What did you lose?', 'openplug-forms' ), $needed ),
				$field( 'text', 'where', __( 'Where?', 'openplug-forms' ), $half ),
				$field( 'date', 'day', __( 'When?', 'openplug-forms' ), $needed + $half ),
				$field( 'textarea', 'look', __( 'What does it look like?', 'openplug-forms' ) ),
				$field( 'file', 'photo', __( 'A photo', 'openplug-forms' ) ),
				$consent,
			),
			__( 'Ask if you found it', 'openplug-forms' ),
			__( 'Thank you. We will look for it and tell you.', 'openplug-forms' ),
		),
		'client'      => array(
			'people',
			'businessman',
			__( 'New customer', 'openplug-forms' ),
			__( 'The details for the first invoice, without ten emails.', 'openplug-forms' ),
			array(
				$field( 'text', 'company', __( 'Company or full name', 'openplug-forms' ), $needed + array( 'autocomplete' => 'organization' ) + $half ),
				$field( 'text', 'tax', __( 'Tax or VAT number', 'openplug-forms' ), $half ),
				$field( 'address', 'address', __( 'Address for the invoices', 'openplug-forms' ), $needed ),
				$name + array( 'help' => __( 'Who we talk to.', 'openplug-forms' ) ) + $half,
				$email + $half,
				$phone + $half,
				$field( 'email', 'invoices', __( 'Email for the invoices', 'openplug-forms' ), $half ),
				$notes,
				$consent,
			),
			__( 'Send my details', 'openplug-forms' ),
			__( 'Thank you. We have all we need.', 'openplug-forms' ),
		),
		'waiver'      => array(
			'people',
			'edit-page',
			__( 'Agreement to sign', 'openplug-forms' ),
			__( 'A text to read and a signature. Change the words: they are only an example.', 'openplug-forms' ),
			array(
				$name + $half,
				$email + $half,
				$field( 'date', 'birth', __( 'Date of birth', 'openplug-forms' ), $needed ),
				$field( 'checkbox', 'read', __( 'I have read the rules and I take part at my own risk', 'openplug-forms' ), $needed ),
				$field( 'checkbox', 'photos', __( 'You can publish photos where I can be seen', 'openplug-forms' ) ),
				$field( 'signature', 'signature', __( 'Signature', 'openplug-forms' ), $needed ),
				$consent,
			),
			__( 'Sign', 'openplug-forms' ),
			__( 'Thank you. We have your signature.', 'openplug-forms' ),
		),
	);
	$steps  = function ( $title ) use ( $field ) {
		return $field( 'step', '', $title );
	};
	$priced = array(
		'estimate'    => array(
			'book',
			'money-alt',
			__( 'Price estimate', 'openplug-forms' ),
			__( 'Three short steps, and the total appears while people choose.', 'openplug-forms' ),
			array(
				$steps( __( 'What you need', 'openplug-forms' ) ),
				$field( 'radio', 'service', __( 'Service', 'openplug-forms' ), $needed + $choices( __( 'Basic', 'openplug-forms' ), __( 'Complete', 'openplug-forms' ), __( 'Complete with support', 'openplug-forms' ) ) + array( 'prices' => "100\n180\n250" ) ),
				$field( 'number', 'hours', __( 'Extra hours', 'openplug-forms' ), array( 'min' => '0', 'max' => '100', 'price' => '40' ) ),
				$steps( __( 'Extras', 'openplug-forms' ) ),
				$field( 'checkboxes', 'extras', __( 'Would you like to add something?', 'openplug-forms' ), $choices( __( 'Express delivery', 'openplug-forms' ), __( 'On-site visit', 'openplug-forms' ) ) + array( 'prices' => "30\n50" ) ),
				$notes,
				$steps( __( 'Your details', 'openplug-forms' ) ),
				$name + $half,
				$email + $half,
				$phone,
				$field( 'total', 'total', __( 'Estimated total', 'openplug-forms' ), array( 'help' => __( 'An estimate: we confirm it when we answer.', 'openplug-forms' ) ) ),
				$consent,
			),
			__( 'Ask for the quote', 'openplug-forms' ),
			__( 'Thank you. We look at your request and send you a quote.', 'openplug-forms' ),
		),
		'products'    => array(
			'book',
			'products',
			__( 'Order from a list', 'openplug-forms' ),
			__( 'Some products with their price, how many of each, and the total.', 'openplug-forms' ),
			array(
				$field( 'number', 'one', __( 'First product', 'openplug-forms' ), $half + array( 'min' => '0', 'max' => '99', 'price' => '12' ) ),
				$field( 'number', 'two', __( 'Second product', 'openplug-forms' ), $half + array( 'min' => '0', 'max' => '99', 'price' => '18' ) ),
				$field( 'number', 'three', __( 'Third product', 'openplug-forms' ), $half + array( 'min' => '0', 'max' => '99', 'price' => '25' ) ),
				$field( 'radio', 'delivery', __( 'How do you want it?', 'openplug-forms' ), $needed + $choices( __( 'I pick it up', 'openplug-forms' ), __( 'Delivery', 'openplug-forms' ) ) + array( 'prices' => "0\n5" ) ),
				$field( 'address', 'address', __( 'Address', 'openplug-forms' ), $needed + array( 'showIf' => 'delivery', 'showIs' => __( 'Delivery', 'openplug-forms' ) ) ),
				$field( 'total', 'total', __( 'Total', 'openplug-forms' ), array( 'help' => __( 'You pay when you receive it.', 'openplug-forms' ) ) ),
				$name + $half,
				$email + $half,
				$needed + $phone,
				$consent,
			),
			__( 'Send the order', 'openplug-forms' ),
			__( 'Thank you. We have your order and will confirm it.', 'openplug-forms' ),
		),
		'gift'        => array(
			'book',
			'tickets',
			__( 'Gift card', 'openplug-forms' ),
			__( 'How much, for whom, and the words to write on it.', 'openplug-forms' ),
			array(
				$field( 'radio', 'amount', __( 'How much?', 'openplug-forms' ), $needed + array( 'options' => "25\n50\n100", 'prices' => "25\n50\n100" ) ),
				$field( 'text', 'for', __( 'Who is it for?', 'openplug-forms' ), $needed + $half ),
				$field( 'date', 'date', __( 'When do you need it?', 'openplug-forms' ), $half ),
				$field( 'textarea', 'words', __( 'What shall we write on it?', 'openplug-forms' ) ),
				$field( 'total', 'total', __( 'Total', 'openplug-forms' ), array( 'help' => __( 'We tell you how to pay when we answer.', 'openplug-forms' ) ) ),
				$name + $half,
				$email + $half,
				$consent,
			),
			__( 'Ask for the gift card', 'openplug-forms' ),
			__( 'Thank you. We will write to you how to pay and how to get it.', 'openplug-forms' ),
		),
	);
	foreach ( $all + $priced as $slug => $form ) {
		$forms[ $locale ][ $slug ] = array_combine( array( 'group', 'icon', 'title', 'text', 'fields', 'button', 'thanks' ), $form );
	}
	return $forms[ $locale ];
}

/**
 * A ready-made form as blocks.
 *
 * @param array $form One of ready_forms().
 * @return string
 */
function ready_content( array $form ) {
	$content = '';
	foreach ( $form['fields'] as $field ) {
		// Not array_filter() alone: a lowest value can be 0.
		$content .= get_comment_delimited_block_content( 'openplug/form-field', array_filter( $field, function ( $value ) { return false !== $value; } ), '' ) . "\n\n";
	}
	return $content . get_comment_delimited_block_content( 'openplug/form-submit', array( 'text' => $form['button'] ), '' );
}

/**
 * Registers them as patterns too, to add their fields to a form that is already there.
 */
function register_patterns() {
	register_block_pattern_category( 'openplug-forms', array( 'label' => __( 'Forms', 'openplug-forms' ) ) );
	foreach ( ready_forms() as $slug => $form ) {
		register_block_pattern(
			'openplug-forms/' . $slug,
			array(
				'title'      => $form['title'],
				'content'    => ready_content( $form ),
				'categories' => array( 'openplug-forms' ),
				'blockTypes' => array( 'core/post-content' ),
				'postTypes'  => array( FORM ),
				'source'     => 'plugin',
			)
		);
	}
}

/**
 * Draws a form in small: each field where it is, as it is.
 *
 * @param array[] $fields Attributes of the fields.
 * @return string SVG.
 */
function picture( array $fields ) {
	$rows = array();
	$left = false; // Whether the last row has a free half.
	foreach ( $fields as $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';
		if ( in_array( $type, array( 'hidden', 'step' ), true ) || ! empty( $field['showIf'] ) ) {
			continue;
		}
		$half = ! empty( $field['half'] );
		if ( $half && $left ) {
			$rows[ count( $rows ) - 1 ][] = $field;
			$left                         = false;
		} else {
			$rows[] = array( $field );
			$left   = $half;
		}
	}
	$height = function ( $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';
		if ( in_array( $type, array( 'radio', 'checkboxes' ), true ) ) {
			return 10 + 9 * max( 1, min( 4, count( field_options( $field + array( 'options' => '' ) ) ) ) );
		}
		return in_array( $type, array( 'textarea', 'signature', 'address' ), true ) ? 42 : ( 'checkbox' === $type ? 8 : 24 );
	};
	$total = 22;
	foreach ( $rows as $row ) {
		$total += max( array_map( $height, $row ) ) + 8;
	}
	$svg = '';
	$y   = 0;
	foreach ( $rows as $row ) {
		foreach ( $row as $place => $field ) {
			$type  = isset( $field['type'] ) ? $field['type'] : 'text';
			$x     = $place ? 104 : 0;
			$wide  = empty( $field['half'] ) ? 200 : 96;
			$label = min( $wide - 12, 14 + 3 * mb_strlen( wp_strip_all_tags( isset( $field['label'] ) ? $field['label'] : '' ) ) );
			if ( 'checkbox' === $type ) {
				$svg .= sprintf( '<rect class="is-box" x="%d" y="%d" width="8" height="8" rx="1.5"/><rect class="is-text" x="%d" y="%d" width="%d" height="3" rx="1.5"/>', $x, $y, $x + 13, $y + 2, min( 130, $label ) );
				continue;
			}
			$svg .= sprintf( '<rect class="is-label" x="%d" y="%d" width="%d" height="4" rx="2"/>', $x, $y, $label );
			if ( 'stars' === $type ) {
				for ( $star = 0; $star < 5; $star++ ) {
					$svg .= sprintf( '<path class="is-line" d="M%d %dl2 4 4.500.500-3.300 3 1 4.500-4.200-2.300-4.200 2.300 1-4.500-3.300-3 4.500-.500z"/>', $x + 7 + 15 * $star, $y + 9 );
				}
				continue;
			}
			if ( 'total' === $type ) {
				$svg .= sprintf( '<rect class="is-label" x="%d" y="%d" width="44" height="8" rx="2"/><path class="is-line" d="M%d %dh%d"/>', $x + $wide - 44, $y + 4, $x, $y + 20, $wide );
				continue;
			}
			if ( in_array( $type, array( 'radio', 'checkboxes' ), true ) ) {
				foreach ( array_slice( field_options( $field + array( 'options' => '' ) ), 0, 4 ) as $line => $option ) {
					$svg .= sprintf( '<rect class="is-box" x="%d" y="%d" width="6" height="6" rx="%d"/><rect class="is-text" x="%d" y="%d" width="%d" height="3" rx="1.5"/>', $x, $y + 10 + 9 * $line, 'radio' === $type ? 3 : 1, $x + 11, $y + 11 + 9 * $line, min( $wide - 24, 10 + 3 * mb_strlen( $option ) ) );
				}
				continue;
			}
			$svg .= sprintf( '<rect class="is-box" x="%d" y="%d" width="%d" height="%d" rx="2"%s/>', $x, $y + 8, $wide, 'textarea' === $type || 'signature' === $type || 'address' === $type ? 34 : 16, 'file' === $type ? ' stroke-dasharray="4 3"' : '' );
			$end  = $x + $wide;
			$mid  = $y + 16;
			if ( 'select' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%d %dl4 4 4-4"/>', $end - 14, $mid - 2 );
			} elseif ( 'date' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%1$d %2$dh9v8h-9zM%1$d %3$dh9"/>', $end - 15, $mid - 4, $mid - 1 );
			} elseif ( 'time' === $type ) {
				$svg .= sprintf( '<circle class="is-line" cx="%1$d" cy="%2$d" r="4.5"/><path class="is-line" d="M%1$d %3$dv3h2"/>', $end - 10, $mid, $mid - 3 );
			} elseif ( 'number' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%1$d %2$dl3-3 3 3M%1$d %3$dl3 3 3-3"/>', $end - 13, $mid - 1, $mid + 2 );
			} elseif ( 'signature' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%1$d %2$dc8-16 14-14 10-2s6 4 12-4 2 10 14 0"/>', $x + 12, $mid + 12 );
			} elseif ( 'address' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%1$d %2$dh%3$dM%4$d %2$dv17"/>', $x, $y + 25, $wide, $x + $wide / 3 );
			} elseif ( 'file' === $type ) {
				$svg .= sprintf( '<path class="is-line" d="M%d %dv-7m-3 3l3-3 3 3"/>', $x + $wide / 2, $mid + 4 );
			}
		}
		$y += max( array_map( $height, $row ) ) + 8;
	}
	$svg .= sprintf( '<rect class="is-button" x="0" y="%d" width="56" height="16" rx="3"/>', $y );
	return '<svg class="opforms-picture" viewBox="-2 -2 204 ' . (int) max( 150, $total ) . '" preserveAspectRatio="xMidYMin meet" aria-hidden="true" focusable="false">' . $svg . '</svg>';
}
