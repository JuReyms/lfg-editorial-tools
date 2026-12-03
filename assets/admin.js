/**
 * Fiche de suivi : le bouton « Insérer la date » place la date et l'heure au curseur,
 * puis passe à la ligne pour continuer à écrire en dessous.
 */
document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest( '.lfg-editorial-insert-date' );
	if ( ! button ) {
		return;
	}
	const field = document.getElementById( button.dataset.target );
	if ( ! field ) {
		return;
	}
	const now = new Date();
	const pad = ( value ) => String( value ).padStart( 2, '0' );
	const stamp = `${ pad( now.getDate() ) }/${ pad( now.getMonth() + 1 ) }/${ now.getFullYear() } à ${ pad( now.getHours() ) }h${ pad( now.getMinutes() ) }`;
	const start = field.selectionStart ?? field.value.length;
	const end = field.selectionEnd ?? start;
	const before = field.value.slice( 0, start );
	// La date commence toujours une ligne, séparée du texte précédent par une ligne vide.
	const prefix = '' === before ? '' : ( before.endsWith( '\n\n' ) ? '' : ( before.endsWith( '\n' ) ? '\n' : '\n\n' ) );
	const insert = `${ prefix }${ stamp }\n`;
	field.setRangeText( insert, start, end, 'end' );
	field.focus();
	field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
} );

/**
 * Mémo de passage : chaque case s'enregistre au clic, sans enregistrer le Retour.
 */
( () => {
	const memo = document.querySelector( '.lfg-editorial-memo' );
	if ( ! memo || ! window.ajaxurl ) {
		return;
	}
	const count = memo.querySelector( '.lfg-editorial-memo-count' );
	const send = async ( fields ) => {
		const body = new URLSearchParams( { action: 'lfg_editorial_memo', post: memo.dataset.post, nonce: memo.dataset.nonce, ...fields } );
		const response = await fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body } );
		const result = await response.json().catch( () => ( {} ) );
		if ( ! response.ok || ! result.success ) {
			throw new Error( result.data?.message || 'Échec de l’enregistrement.' );
		}
		count.textContent = result.data.count;
		return result.data;
	};
	memo.addEventListener( 'change', async ( event ) => {
		const box = event.target;
		if ( 'checkbox' !== box.type ) {
			return;
		}
		const mention = box.closest( 'li' ).querySelector( '.lfg-editorial-memo-by' );
		box.disabled = true;
		try {
			const data = await send( { item: box.value, checked: box.checked ? '1' : '0' } );
			mention.textContent = box.checked ? data.mention : '';
		} catch ( error ) {
			box.checked = ! box.checked;
			window.alert( error.message );
		} finally {
			box.disabled = false;
		}
	} );
	memo.querySelector( '.lfg-editorial-memo-reset' )?.addEventListener( 'click', async () => {
		try {
			await send( { mode: 'reset' } );
			memo.querySelectorAll( 'input[type="checkbox"]' ).forEach( ( box ) => {
				box.checked = false;
			} );
			memo.querySelectorAll( '.lfg-editorial-memo-by' ).forEach( ( mention ) => {
				mention.textContent = '';
			} );
		} catch ( error ) {
			window.alert( error.message );
		}
	} );
} )();

/**
 * Liste du mémo : « Ajouter un point » ajoute une ligne vide à la fin du tableau.
 */
document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest( '.lfg-editorial-memo-add' );
	if ( ! button ) {
		return;
	}
	const body = button.closest( 'form' ).querySelector( '.lfg-editorial-memo-settings tbody' );
	const index = body.rows.length;
	const row = body.rows[ index - 1 ].cloneNode( true );
	row.querySelectorAll( 'input' ).forEach( ( input ) => {
		input.name = input.name.replace( /memo\[\d+\]/, `memo[${ index }]` );
		if ( 'checkbox' === input.type ) {
			input.checked = input.name.endsWith( '[active]' );
		} else if ( input.name.endsWith( '[order]' ) ) {
			input.value = String( index + 1 );
		} else {
			input.value = '';
		}
	} );
	// Une nouvelle ligne n'a rien à supprimer.
	row.querySelector( 'input[name$="[delete]"]' )?.remove();
	const label = row.querySelector( 'input[name$="[label]"]' );
	label.placeholder = button.dataset.placeholder || label.placeholder || '';
	body.appendChild( row );
	label.focus();
} );

/**
 * Échanges, façon messagerie : le fil s'ouvre sur le message le plus récent,
 * et Ctrl + Entrée (ou Cmd + Entrée) envoie le message en cours.
 */
( () => {
	const panel = document.querySelector( '.lfg-editorial-thread-panel' );
	const thread = panel?.querySelector( '.lfg-editorial-thread-scroll' );
	// Hauteur du panneau : du haut du panneau jusqu'au bas de l'écran, pour que la zone d'écriture soit visible
	// dès l'ouverture. Si l'en-tête prend trop de place, le panneau prend tout l'écran sous la barre d'administration.
	const size = () => {
		if ( ! panel ) {
			return;
		}
		const bar = document.getElementById( 'wpadminbar' )?.offsetHeight || 0;
		const top = panel.getBoundingClientRect().top + window.scrollY;
		// Une marge en bas, pour que le champ d'écriture ne colle pas au bord de l'écran.
		const fit = window.innerHeight - top - 32;
		const height = fit >= 340 ? fit : window.innerHeight - bar - 32;
		panel.style.setProperty( '--lfg-chat-height', `${ Math.max( 360, Math.round( height ) ) }px` );
		panel.classList.add( 'is-sized' );
	};
	size();
	window.addEventListener( 'resize', size );
	if ( thread ) {
		thread.scrollTop = thread.scrollHeight;
	}
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Enter' !== event.key || ! ( event.ctrlKey || event.metaKey ) ) {
			return;
		}
		const field = event.target.closest( '.lfg-editorial-composer textarea' );
		if ( ! field || ! field.form ) {
			return;
		}
		event.preventDefault();
		field.form.requestSubmit( field.form.querySelector( '.lfg-editorial-send' ) );
	} );
} )();

/**
 * Fiche de suivi, façon messagerie : panneau des détails, menu de l'état, champ qui grandit.
 */
( () => {
	const page = document.querySelector( '.lfg-editorial-followup' );
	const details = document.getElementById( 'lfg-editorial-details' );
	if ( ! page || ! details ) {
		return;
	}
	const toggle = page.querySelector( '.lfg-editorial-details-toggle' );
	const backdrop = page.querySelector( '.lfg-editorial-details-backdrop' );
	const wide = window.matchMedia( '(min-width: 1101px)' );
	const key = 'lfgEditorialDetails';
	// Grand écran : le panneau est une colonne, ouverte sauf si on l'a fermée. Ailleurs : un tiroir, fermé au départ.
	const isOpen = () => ( wide.matches ? ! page.classList.contains( 'is-details-hidden' ) : page.classList.contains( 'is-details-open' ) );
	const sync = () => {
		toggle?.setAttribute( 'aria-expanded', String( isOpen() ) );
		if ( backdrop ) {
			backdrop.hidden = wide.matches || ! isOpen();
		}
	};
	const setOpen = ( open ) => {
		if ( wide.matches ) {
			page.classList.toggle( 'is-details-hidden', ! open );
			try {
				window.localStorage.setItem( key, open ? 'open' : 'hidden' );
			} catch ( e ) {}
		} else {
			page.classList.toggle( 'is-details-open', open );
			if ( open ) {
				details.querySelector( '.lfg-editorial-details-close' )?.focus();
			} else {
				toggle?.focus();
			}
		}
		sync();
		window.dispatchEvent( new Event( 'resize' ) );
	};
	try {
		if ( 'hidden' === window.localStorage.getItem( key ) ) {
			page.classList.add( 'is-details-hidden' );
		}
	} catch ( e ) {}
	sync();
	wide.addEventListener( 'change', () => {
		page.classList.remove( 'is-details-open' );
		sync();
	} );
	toggle?.addEventListener( 'click', () => setOpen( ! isOpen() ) );
	details.querySelector( '.lfg-editorial-details-close' )?.addEventListener( 'click', () => setOpen( false ) );
	backdrop?.addEventListener( 'click', () => setOpen( false ) );
	// « La lire » : ouvre le panneau sur la section voulue.
	page.querySelectorAll( '.lfg-editorial-details-open' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			setOpen( true );
			const target = document.getElementById( button.dataset.target );
			if ( target ) {
				target.open = true;
				target.scrollIntoView( { block: 'nearest' } );
			}
		} );
	} );
	// Menu de l'état et fenêtre de la consigne générale : un seul ouvert à la fois, fermés en cliquant ailleurs ou avec Échap.
	const pops = [ ...page.querySelectorAll( '.lfg-editorial-state-menu, .lfg-editorial-brief-pop' ) ];
	pops.forEach( ( pop ) => {
		pop.addEventListener( 'toggle', () => {
			if ( ! pop.open ) {
				return;
			}
			pops.forEach( ( other ) => {
				if ( other !== pop ) {
					other.open = false;
				}
			} );
			// La consigne générale ouverte compte comme lue : le point rouge ne reviendra pas.
			if ( pop.classList.contains( 'is-new' ) && window.ajaxurl ) {
				pop.classList.remove( 'is-new' );
				pop.querySelector( '.lfg-editorial-dot' )?.remove();
				fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'lfg_editorial_brief_seen', nonce: pop.dataset.nonce } ) } );
			}
		} );
		pop.querySelector( '.lfg-editorial-pop-close' )?.addEventListener( 'click', () => {
			pop.open = false;
			pop.querySelector( 'summary' )?.focus();
		} );
	} );
	document.addEventListener( 'click', ( event ) => {
		pops.forEach( ( pop ) => {
			if ( pop.open && ! pop.contains( event.target ) ) {
				pop.open = false;
			}
		} );
	} );
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' !== event.key ) {
			return;
		}
		const open = pops.find( ( pop ) => pop.open );
		if ( open ) {
			open.open = false;
			open.querySelector( 'summary' )?.focus();
		} else if ( ! wide.matches && page.classList.contains( 'is-details-open' ) ) {
			setOpen( false );
		}
	} );
	// Le champ d'écriture grandit avec le texte, jusqu'à un tiers de l'écran.
	const field = page.querySelector( '.lfg-editorial-composer textarea' );
	const grow = () => {
		if ( ! field ) {
			return;
		}
		field.style.height = 'auto';
		field.style.height = `${ Math.min( field.scrollHeight, Math.round( window.innerHeight * 0.35 ) ) }px`;
	};
	field?.addEventListener( 'input', grow );
	grow();
	// Le champ reste agrandi tant qu'on écrit dedans ou qu'il contient du texte.
	const composer = field?.closest( '.lfg-editorial-composer' );
	const writing = ( focused ) => composer?.classList.toggle( 'is-writing', focused || '' !== field.value.trim() );
	field?.addEventListener( 'focus', () => writing( true ) );
	field?.addEventListener( 'blur', () => writing( false ) );
} )();
