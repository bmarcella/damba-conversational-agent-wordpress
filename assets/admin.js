/* Damba admin app. No innerHTML: every value from Damba or the user goes through textContent. */
( function () {
	'use strict';
	var C = window.dambaCA;
	var root = document.getElementById( 'damba-ca-app' );
	if ( ! C || ! root ) {
		return;
	}
	var S = C.strings;
	var canWrite = C.scopes.indexOf( 'dossier:write' ) !== -1;
	var canVisitors = C.scopes.indexOf( 'visitors:read' ) !== -1;
	var dossier = null;
	var current = 'dossier';
	var panel;

	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) {
				el.textContent = attrs[ k ];
			} else if ( k === 'on' ) {
				Object.keys( attrs.on ).forEach( function ( ev ) {
					el.addEventListener( ev, attrs.on[ ev ] );
				} );
			} else if ( attrs[ k ] !== false && attrs[ k ] !== null && attrs[ k ] !== undefined ) {
				el.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				el.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return el;
	}

	function post( action, fields ) {
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce', C.nonce );
		Object.keys( fields ).forEach( function ( k ) {
			fd.append( k, fields[ k ] );
		} );
		return fetch( C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) {
				return r.json().catch( function () {
					return { success: false };
				} );
			} )
			.then( function ( j ) {
				if ( ! j.success ) {
					throw new Error( ( j.data && j.data.message ) || S.error );
				}
				return j.data;
			} );
	}

	function api( key, params ) {
		return post( 'damba_ca_api', { key: key, params: JSON.stringify( params || {} ) } );
	}

	function list( d, names ) {
		if ( Array.isArray( d ) ) {
			return d;
		}
		for ( var i = 0; i < names.length; i++ ) {
			if ( d && Array.isArray( d[ names[ i ] ] ) ) {
				return d[ names[ i ] ];
			}
		}
		return [];
	}

	function notice( box, msg, ok ) {
		box.className = 'damba-ca-msg ' + ( ok ? 'is-ok' : 'is-bad' );
		box.textContent = msg;
	}

	function when( s ) {
		var d = new Date( s );
		return isNaN( d ) ? '' : d.toLocaleString();
	}

	/* Form builder: spec = [{k,type,label,options,min}] -> {el, values()} */
	function form( spec, data ) {
		var wrap = h( 'div', { 'class': 'damba-ca-form' } );
		var getters = {};
		spec.forEach( function ( f ) {
			var id = 'dca-' + f.k;
			var v = data[ f.k ];
			var input;
			if ( f.type === 'textarea' || f.type === 'lines' ) {
				input = h( 'textarea', { id: id, rows: f.rows || 3, 'class': 'large-text', disabled: ! canWrite } );
				input.value = f.type === 'lines' ? ( v || [] ).join( '\n' ) : ( v || '' );
				getters[ f.k ] = function () {
					return input.value;
				};
			} else if ( f.type === 'select' ) {
				input = h( 'select', { id: id, disabled: ! canWrite }, f.options.map( function ( o ) {
					return h( 'option', { value: o[ 0 ], text: o[ 1 ] } );
				} ) );
				input.value = v || f.options[ 0 ][ 0 ];
				getters[ f.k ] = function () {
					return input.value;
				};
			} else if ( f.type === 'bool' ) {
				input = h( 'input', { id: id, type: 'checkbox', disabled: ! canWrite } );
				input.checked = !! v;
				getters[ f.k ] = function () {
					return input.checked;
				};
			} else {
				input = h( 'input', { id: id, type: f.type === 'int' ? 'number' : 'text', min: f.type === 'int' ? 0 : false, 'class': 'regular-text', disabled: ! canWrite } );
				input.value = v === null || v === undefined ? '' : String( v );
				getters[ f.k ] = function () {
					return f.type === 'int' ? ( String( input.value ).trim() === '' ? null : String( input.value ) ) : input.value;
				};
			}
			var label = h( 'label', { 'for': id, text: f.label } );
			wrap.appendChild( h( 'p', { 'class': f.type === 'bool' ? 'damba-ca-check' : '' }, f.type === 'bool' ? [ input, ' ', label ] : [ label, h( 'br' ), input ] ) );
		} );
		return {
			el: wrap,
			values: function () {
				var out = {};
				Object.keys( getters ).forEach( function ( k ) {
					out[ k ] = getters[ k ]();
				} );
				return out;
			},
		};
	}

	function saveBar( onSave ) {
		var msg = h( 'span', { 'class': 'damba-ca-msg' } );
		var btn = h( 'button', { type: 'button', 'class': 'button button-primary', text: S.save, disabled: ! canWrite, on: {
			click: function () {
				btn.disabled = true;
				onSave().then( function () {
					notice( msg, S.saved, true );
				} ).catch( function ( e ) {
					notice( msg, e.message, false );
				} ).then( function () {
					btn.disabled = ! canWrite;
				} );
			},
		} } );
		return h( 'p', {}, [ btn, ' ', msg, canWrite ? null : h( 'em', { text: ' ' + S.read_only } ) ] );
	}

	function pager( page, onGo ) {
		var limit = page.limit || 50;
		var off = page.offset || 0;
		return h( 'p', { 'class': 'damba-ca-pager' }, [
			h( 'button', { type: 'button', 'class': 'button', text: S.previous, disabled: off <= 0, on: { click: function () {
				onGo( Math.max( 0, off - limit ) );
			} } } ),
			' ',
			h( 'span', { text: ( off + 1 ) + ' - ' + Math.min( page.total || 0, off + limit ) + ' / ' + ( page.total || 0 ) } ),
			' ',
			h( 'button', { type: 'button', 'class': 'button', text: S.next, disabled: off + limit >= ( page.total || 0 ), on: { click: function () {
				onGo( off + limit );
			} } } ),
		] );
	}

	function table( head, rows ) {
		if ( ! rows.length ) {
			return h( 'p', { text: S.empty } );
		}
		return h( 'table', { 'class': 'widefat striped' }, [
			h( 'thead', {}, [ h( 'tr', {}, head.map( function ( t ) {
				return h( 'th', { text: t } );
			} ) ) ] ),
			h( 'tbody', {}, rows ),
		] );
	}

	function cell( c ) {
		return h( 'td', {}, [ c === null || c === undefined ? '' : ( typeof c === 'object' && c.nodeType ? c : String( c ) ) ] );
	}

	/* ---- tabs ---- */
	var tabs = {
		dossier: function ( box ) {
			var f = form( [
				{ k: 'title', type: 'text', label: S.f_title },
				{ k: 'slug', type: 'text', label: S.f_slug },
				{ k: 'description', type: 'textarea', label: S.f_description },
				{ k: 'objective', type: 'text', label: S.f_objective },
				{ k: 'lang', type: 'select', label: S.f_lang, options: [ [ 'fr', S.lang_fr ], [ 'en', S.lang_en ] ] },
				{ k: 'welcomeMessage', type: 'textarea', label: S.f_welcome },
				{ k: 'suggestedQuestions', type: 'lines', label: S.f_questions, rows: 5 },
				{ k: 'privacyUrl', type: 'text', label: S.f_privacy },
				{ k: 'returnUrl', type: 'text', label: S.f_return },
				{ k: 'recordsPolicy', type: 'select', label: S.f_records, options: [ [ 'none', S.rec_none ], [ 'aggregates', S.rec_aggregates ], [ 'read', S.rec_read ] ] },
				{ k: 'requireOtp', type: 'bool', label: S.f_otp },
				{ k: 'noForms', type: 'bool', label: S.f_noforms },
				{ k: 'hideSources', type: 'bool', label: S.f_hidesources },
				{ k: 'allowVoice', type: 'bool', label: S.f_voice },
				{ k: 'allowImages', type: 'bool', label: S.f_images },
				{ k: 'allowStream', type: 'bool', label: S.f_stream },
				{ k: 'notifyOnVisitor', type: 'bool', label: S.f_notify },
				{ k: 'dailyBudget', type: 'int', label: S.f_budget },
				{ k: 'maxMessagesPerVisitor', type: 'int', label: S.f_maxvisitor },
				{ k: 'maxMessagesPerDay', type: 'int', label: S.f_maxday },
			], dossier );
			var pub = dossier.status === 'published';
			var pubMsg = h( 'span', { 'class': 'damba-ca-msg' } );
			var pubBtn = h( 'button', { type: 'button', 'class': 'button', disabled: ! canWrite, text: pub ? S.unpublish : S.publish, on: { click: function () {
				pubBtn.disabled = true;
				api( pub ? 'unpublish' : 'publish' ).then( reload ).catch( function ( e ) {
					notice( pubMsg, e.message, false );
					pubBtn.disabled = ! canWrite;
				} );
			} } } );
			box.appendChild( h( 'p', {}, [ h( 'strong', { text: S.status + ': ' } ), pub ? S.published : S.not_published, ' ', pubBtn, ' ', pubMsg ] ) );
			box.appendChild( f.el );
			box.appendChild( saveBar( function () {
				return api( 'dossier_save', { payload: f.values() } ).then( reload );
			} ) );
		},

		prompt: function ( box ) {
			var f = form( [
				{ k: 'valetPrompt', type: 'textarea', label: S.f_prompt, rows: 10 },
				{ k: 'valetPlugs', type: 'bool', label: S.f_plugs },
				{ k: 'valetCrossLanguage', type: 'bool', label: S.f_cross },
				{ k: 'valetWordRepair', type: 'bool', label: S.f_repair },
				{ k: 'valetStructureCheck', type: 'bool', label: S.f_structure },
			], dossier );
			box.appendChild( f.el );
			box.appendChild( saveBar( function () {
				return api( 'dossier_save', { payload: f.values() } ).then( reload );
			} ) );
			var out = h( 'span', { 'class': 'damba-ca-msg' } );
			box.appendChild( h( 'p', {}, [
				h( 'button', { type: 'button', 'class': 'button', text: S.validate, disabled: ! canWrite, on: { click: function () {
					api( 'valet_validate' ).then( function ( d ) {
						notice( out, S.validated + ' ' + ( ( d && ( d.valetReason || d.valetStatus || d.status ) ) || '' ), true );
						return reload();
					} ).catch( function ( e ) {
						notice( out, e.message, false );
					} );
				} } } ),
				' ', out,
			] ) );
			if ( dossier.valetStatus ) {
				box.appendChild( h( 'p', { text: S.prompt_status + ': ' + dossier.valetStatus + ( dossier.valetReason ? ' - ' + dossier.valetReason : '' ) } ) );
			}
		},

		documents: function ( box ) {
			var body = h( 'div' );
			box.appendChild( body );
			function draw( docs ) {
				body.textContent = '';
				body.appendChild( table( [ S.col_name, S.doc_attached, S.doc_facts, '' ], docs.map( function ( d ) {
					var chk = h( 'input', { type: 'checkbox', disabled: ! canWrite || d.excluded } );
					chk.checked = !! d.attached;
					chk.addEventListener( 'change', function () {
						api( 'docs_attach', { name: d.name, attached: chk.checked } ).then( function () {
							d.attached = chk.checked;
						} ).catch( function ( e ) {
							chk.checked = ! chk.checked;
							window.alert( e.message );
						} );
					} );
					var btn = h( 'button', { type: 'button', 'class': 'button button-small', disabled: ! canWrite, text: d.excluded ? S.doc_restore : S.doc_retire, on: { click: function () {
						btn.disabled = true;
						api( d.excluded ? 'docs_restore' : 'docs_retire', { name: d.name } ).then( function ( r ) {
							draw( list( r && r.documents ? r.documents : r, [ 'documents' ] ) );
						} ).catch( function ( e ) {
							window.alert( e.message );
							btn.disabled = ! canWrite;
						} );
					} } } );
					return h( 'tr', {}, [ cell( d.name + ( d.excluded ? ' (' + S.doc_retired + ')' : '' ) ), cell( chk ), cell( d.facts ), cell( btn ) ] );
				} ) ) );
			}
			api( 'docs_list' ).then( function ( d ) {
				draw( list( d, [ 'documents', 'rows' ] ) );
			} ).catch( function ( e ) {
				body.textContent = e.message;
			} );
		},

		actions: function ( box ) {
			var body = h( 'div', { text: S.loading } );
			box.appendChild( body );
			api( 'tools_list' ).then( function ( d ) {
				var rows = list( d, [ 'tools', 'rows' ] );
				body.textContent = '';
				if ( ! rows.length ) {
					body.appendChild( h( 'p', { text: S.empty } ) );
				}
				rows.forEach( function ( t ) {
					var chk = h( 'input', { type: 'checkbox', disabled: ! canWrite } );
					chk.checked = !! t.enabled;
					var desc = h( 'input', { type: 'text', 'class': 'large-text', maxlength: 500, disabled: ! canWrite, 'aria-label': S.tool_desc } );
					desc.value = t.description || '';
					var msg = h( 'span', { 'class': 'damba-ca-msg' } );
					function save() {
						api( 'tools_set', { flow: t.flow, enabled: chk.checked, description: desc.value, params: t.params || [] } ).then( function () {
							notice( msg, S.saved, true );
						} ).catch( function ( e ) {
							notice( msg, e.message, false );
						} );
					}
					chk.addEventListener( 'change', save );
					desc.addEventListener( 'change', save );
					body.appendChild( h( 'div', { 'class': 'damba-ca-card' }, [
						h( 'p', {}, [ chk, ' ', h( 'strong', { text: t.name || t.flow } ), ' - ', S.tool_enabled ] ),
						h( 'p', {}, [ desc ] ),
						msg,
					] ) );
				} );
			} ).catch( function ( e ) {
				body.textContent = e.message;
			} );
		},

		visitors: function ( box ) {
			if ( ! canVisitors ) {
				box.appendChild( h( 'p', { text: S.no_scope_visitors } ) );
				return;
			}
			var body = h( 'div' );
			box.appendChild( body );
			function load( offset ) {
				api( 'visitors_list', { limit: 25, offset: offset } ).then( function ( page ) {
					body.textContent = '';
					var thread = h( 'div', { 'class': 'damba-ca-thread' } );
					var rows = ( page.rows || [] ).map( function ( v ) {
						var b = h( 'button', { type: 'button', 'class': 'button button-small', text: S.open_thread, on: { click: function () {
							api( 'visitor_thread', { id: v.id } ).then( function ( m ) {
								thread.textContent = '';
								list( m, [ 'messages', 'rows' ] ).forEach( function ( x ) {
									thread.appendChild( h( 'p', { 'class': 'damba-ca-' + x.from_role }, [ h( 'strong', { text: ( x.from_role === 'user' ? ( v.name || '?' ) : 'Damba AI' ) + ' ' } ), h( 'small', { text: when( x.created_at ) } ), h( 'br' ), x.text || '' ] ) );
								} );
							} ).catch( function ( e ) {
								thread.textContent = e.message;
							} );
						} } } );
						return h( 'tr', {}, [ cell( v.name ), cell( v.email ), cell( v.messages ), cell( when( v.last_seen_at ) ), cell( b ) ] );
					} );
					body.appendChild( table( [ S.col_name, S.col_email, S.col_messages, S.col_last, '' ], rows ) );
					body.appendChild( pager( page, load ) );
					body.appendChild( thread );
				} ).catch( function ( e ) {
					body.textContent = e.message;
				} );
			}
			load( 0 );
		},

		unanswered: function ( box ) {
			var body = h( 'div' );
			box.appendChild( body );
			function load( offset ) {
				api( 'unanswered_list', { limit: 25, offset: offset } ).then( function ( page ) {
					body.textContent = '';
					var states = [ [ 'new', S.st_new ], [ 'handled', S.st_handled ], [ 'ignored', S.st_ignored ] ];
					var rows = ( page.rows || [] ).map( function ( q ) {
						var sel = h( 'select', { disabled: ! canWrite, 'aria-label': S.col_state }, states.map( function ( s ) {
							return h( 'option', { value: s[ 0 ], text: s[ 1 ] } );
						} ) );
						sel.value = q.status;
						sel.addEventListener( 'change', function () {
							api( 'unanswered_status', { id: q.id, status: sel.value } ).catch( function ( e ) {
								window.alert( e.message );
								sel.value = q.status;
							} );
						} );
						return h( 'tr', {}, [ cell( q.text ), cell( q.asked ), cell( when( q.last_at ) ), cell( sel ) ] );
					} );
					var extra = [];
					var forms = h( 'select', { disabled: ! canWrite, id: 'dca-unansweredForm' }, [ h( 'option', { value: '', text: S.none } ) ].concat( ( page.forms || [] ).map( function ( f ) {
						return h( 'option', { value: f.slug, text: f.title || f.slug } );
					} ) ) );
					forms.value = page.unansweredForm || '';
					extra.push( h( 'p', {}, [ h( 'label', { 'for': 'dca-unansweredForm', text: S.unanswered_form + ' ' } ), forms ] ) );
					var flows = h( 'select', { disabled: ! canWrite, id: 'dca-unansweredFlow' }, [ h( 'option', { value: '', text: S.none } ) ].concat( ( page.flows || [] ).map( function ( f ) {
						return h( 'option', { value: f, text: f } );
					} ) ) );
					flows.value = page.unansweredFlow || '';
					extra.push( h( 'p', {}, [ h( 'label', { 'for': 'dca-unansweredFlow', text: S.unanswered_flow + ' ' } ), flows ] ) );
					var wasFlow = page.unansweredFlow || '';
					extra.push( saveBar( function () {
						return api( 'dossier_save', { payload: { unansweredForm: forms.value } } ).then( function () {
							if ( flows.value !== wasFlow ) {
								var p = flows.value
									? api( 'tools_set', { flow: flows.value, enabled: true, kind: 'unanswered' } )
									: api( 'tools_set', { flow: wasFlow, enabled: false, kind: 'unanswered' } );
								return p.then( function () {
									wasFlow = flows.value;
								} );
							}
						} );
					} ) );
					extra.forEach( function ( e ) {
						body.appendChild( e );
					} );
					body.appendChild( table( [ S.col_question, S.col_asked, S.col_last, S.col_state ], rows ) );
					body.appendChild( pager( page, load ) );
				} ).catch( function ( e ) {
					body.textContent = e.message;
				} );
			}
			load( 0 );
		},

		display: function ( box ) {
			var d = C.display;
			var f = form( [
				{ k: 'enabled', type: 'bool', label: S.d_enabled },
				{ k: 'mode', type: 'select', label: S.d_mode, options: [ [ 'bubble', S.d_bubble ], [ 'inline', S.d_inline ] ] },
				{ k: 'icon', type: 'select', label: S.d_icon, options: [ 'valet', 'chat', 'message', 'question', 'sparkle', 'none' ].map( function ( i ) {
					return [ i, i ];
				} ) },
				{ k: 'label', type: 'text', label: S.d_label },
				{ k: 'scope', type: 'select', label: S.d_scope, options: [ [ 'all', S.d_all ], [ 'only', S.d_only ], [ 'except', S.d_except ] ] },
			], d );
			var colors = form( [
				{ k: 'bubbleColor', type: 'text', label: S.d_color },
				{ k: 'bubbleTextColor', type: 'text', label: S.d_text_color },
			], dossier );
			var picks = ( C.pages || [] ).map( function ( p ) {
				var c = h( 'input', { type: 'checkbox', value: p.id, disabled: ! canWrite } );
				c.checked = d.page_ids.indexOf( p.id ) !== -1;
				return { c: c, el: h( 'label', { 'class': 'damba-ca-page' }, [ c, ' ' + ( p.title || '#' + p.id ) ] ) };
			} );
			box.appendChild( f.el );
			box.appendChild( colors.el );
			box.appendChild( h( 'div', { 'class': 'damba-ca-pages' }, picks.map( function ( p ) {
				return p.el;
			} ) ) );
			box.appendChild( h( 'p', { 'class': 'description', text: S.d_help } ) );
			if ( dossier.status !== 'published' ) {
				box.appendChild( h( 'p', { 'class': 'description', text: S.d_unpublished } ) );
			}
			box.appendChild( saveBar( function () {
				var vals = f.values();
				vals.page_ids = picks.filter( function ( p ) {
					return p.c.checked;
				} ).map( function ( p ) {
					return parseInt( p.c.value, 10 );
				} );
				return post( 'damba_ca_display', { display: JSON.stringify( vals ) } ).then( function ( saved ) {
					C.display = saved;
					return api( 'dossier_save', { payload: colors.values() } );
				} ).then( reload );
			} ) );
		},

		usage: function ( box ) {
			var body = h( 'div' );
			var sel = h( 'select', { 'aria-label': S.u_days }, [ 7, 30, 90, 365 ].map( function ( n ) {
				return h( 'option', { value: n, text: String( n ) } );
			} ) );
			sel.value = '30';
			box.appendChild( h( 'p', {}, [ S.u_days + ' ', sel ] ) );
			box.appendChild( body );
			function load() {
				api( 'usage', { days: parseInt( sel.value, 10 ) } ).then( function ( d ) {
					body.textContent = '';
					body.appendChild( table( [ S.col_day, S.col_messages, S.col_tokens ], list( d, [ 'days', 'rows' ] ).map( function ( r ) {
						return h( 'tr', {}, [ cell( r.day ), cell( r.messages ), cell( r.tokens ) ] );
					} ) ) );
				} ).catch( function ( e ) {
					body.textContent = e.message;
				} );
			}
			sel.addEventListener( 'change', load );
			load();
		},
	};

	var order = [ 'dossier', 'prompt', 'documents', 'actions', 'visitors', 'unanswered', 'display', 'usage' ];

	function show( name ) {
		current = name;
		if ( window.history && history.replaceState ) {
			history.replaceState( null, '', '#' + name );
		}
		Array.prototype.forEach.call( root.querySelectorAll( '.nav-tab' ), function ( a ) {
			a.classList.toggle( 'nav-tab-active', a.getAttribute( 'data-tab' ) === name );
		} );
		panel.textContent = '';
		tabs[ name ]( panel );
	}

	function reload() {
		return api( 'dossier_get' ).then( function ( d ) {
			dossier = d || {};
			show( current );
		} );
	}

	api( 'dossier_get' ).then( function ( d ) {
		dossier = d || {};
		root.textContent = '';
		var nav = h( 'nav', { 'class': 'nav-tab-wrapper' }, order.map( function ( name ) {
			return h( 'a', { href: '#' + name, 'data-tab': name, 'class': 'nav-tab', text: S[ 'tab_' + name ], on: { click: function ( ev ) {
				ev.preventDefault();
				show( name );
			} } } );
		} ) );
		panel = h( 'div', { 'class': 'damba-ca-panel' } );
		root.appendChild( nav );
		root.appendChild( panel );
		var want = ( location.hash || '' ).slice( 1 );
		show( order.indexOf( want ) !== -1 ? want : 'dossier' );
	} ).catch( function ( e ) {
		root.textContent = e.message;
	} );
}() );
