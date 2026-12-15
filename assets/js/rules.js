/**
 * sugarcommerce/rules: what the rule screens do in the browser.
 *
 * Plain script (jQuery, which the shop's selects talk through). Three
 * behaviours, each switched on by a data attribute in the markup:
 *
 * - `data-rules-show='{"field":["value",…],…}'`: shown only while every
 *   named field in the same form has one of its values (a checkbox reads
 *   "1" ticked, "" not; a multiple select any of its chosen values).
 * - `data-rules-quantities`: a list with a number for each product chosen in
 *   the select named by `data-select`; a new choice gets 1, a removed one
 *   goes, a number already typed stays. `data-name` is the inputs' name
 *   (`name[choice]`), `data-max` and `data-label` their maximum and
 *   spoken label.
 * - `data-rules-confirm="Question?"`: a link that goes only when answered yes.
 */
( function ( $ ) {
	'use strict';

	/**
	 * A field's values in a form.
	 *
	 * @param {HTMLFormElement} form The form.
	 * @param {string}          name The field's name (`name` or `name[]`).
	 * @return {string[]} Its values.
	 */
	const values = ( form, name ) => {
		const fields = [ ...form.querySelectorAll( `[name="${ name }"], [name="${ name }[]"]` ) ];

		return fields.flatMap( ( field ) => {
			if ( 'checkbox' === field.type || 'radio' === field.type ) {
				return field.checked ? [ field.value ] : ( 'checkbox' === field.type ? [ '' ] : [] );
			}

			if ( field.multiple ) {
				return [ ...field.selectedOptions ].map( ( option ) => option.value );
			}

			return [ field.value ];
		} );
	};

	/**
	 * Show or hide the dependent parts of a form.
	 *
	 * @param {HTMLFormElement} form The form.
	 * @return {void}
	 */
	const showWhen = ( form ) => {
		form.querySelectorAll( '[data-rules-show]' ).forEach( ( part ) => {
			let rule = {};

			try {
				rule = JSON.parse( part.dataset.rulesShow );
			} catch {
				return;
			}

			const shown = Object.entries( rule ).every( ( [ name, allowed ] ) =>
				values( form, name ).some( ( value ) => allowed.includes( value ) )
			);

			part.hidden = ! shown;
		} );
	};

	/**
	 * One quantity row.
	 *
	 * @param {HTMLElement} list   The list.
	 * @param {string}      choice The choice: `12`, or `12_2` for a price option.
	 * @param {string}      name   What the product is called.
	 * @return {HTMLLIElement} The row.
	 */
	const quantityRow = ( list, choice, name ) => {
		const row = document.createElement( 'li' );
		const label = document.createElement( 'label' );
		const text = document.createElement( 'span' );
		const hint = document.createElement( 'span' );
		const input = document.createElement( 'input' );

		row.dataset.choice = choice;
		text.className = 'rules-quantities__name';
		text.textContent = name;
		hint.className = 'screen-reader-text';
		hint.textContent = list.dataset.label || '';

		Object.assign( input, {
			type: 'number',
			className: 'small-text',
			name: `${ list.dataset.name }[${ choice }]`,
			value: '1',
			min: '1',
			max: list.dataset.max || '',
			step: '1',
		} );

		label.append( text, hint, input );
		row.append( label );

		return row;
	};

	/**
	 * Keep a quantity list in step with its select.
	 *
	 * @param {HTMLElement} list The list.
	 * @return {void}
	 */
	const quantities = ( list ) => {
		const select = document.querySelector( list.dataset.select );

		if ( ! select ) {
			return;
		}

		const sync = () => {
			const rows = new Map( [ ...list.children ].map( ( row ) => [ row.dataset.choice, row ] ) );
			const chosen = [ ...select.selectedOptions ].filter( ( option ) => '' !== option.value );

			list.replaceChildren(
				...chosen.map( ( option ) => rows.get( option.value ) ?? quantityRow( list, option.value, option.textContent.trim() ) )
			);
			list.hidden = 0 === chosen.length;
		};

		sync();
		$( select ).on( 'change', sync );
	};

	$( () => {
		document.querySelectorAll( 'form' ).forEach( ( form ) => {
			if ( ! form.querySelector( '[data-rules-show]' ) ) {
				return;
			}

			showWhen( form );
			// The shop's selects say they changed through jQuery as well as
			// the page; a jQuery listener hears both.
			$( form ).on( 'change input', () => showWhen( form ) );
		} );

		document.querySelectorAll( '[data-rules-quantities]' ).forEach( quantities );
	} );

	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( '[data-rules-confirm]' );

		// eslint-disable-next-line no-alert -- the plain question WordPress asks before deleting, too.
		if ( link && link.dataset.rulesConfirm && ! window.confirm( link.dataset.rulesConfirm ) ) {
			event.preventDefault();
		}
	} );
} )( jQuery );
