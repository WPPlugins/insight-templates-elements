( function () {
	'use strict';

	if ( ! window.wp || ! wp.data || ! wp.i18n ) {
		return;
	}

	var __ = wp.i18n.__;
	var MARK = 'data-fse-ta-template-notice';
	var SITE_NOTICE_ID = 'fse-ta-site-editor-hf-notice';
	var siteNoticeTimer = null;
	var lastSiteNoticeText = '';

	function getCfg() {
		return window.fseTaEditor || {};
	}

	function getRecord() {
		var core = wp.data.select( 'core' );
		var ed = wp.data.select( 'core/editor' );
		if ( ! core || ! ed ) {
			return null;
		}
		var type = ed.getCurrentPostType();
		var id = ed.getCurrentPostId();
		if ( ! type || ! id ) {
			return null;
		}
		var args = [ 'postType', type, id ];
		if ( ! core.hasFinishedResolution( 'getEntityRecord', args ) ) {
			return null;
		}
		return core.getEntityRecord( 'postType', type, id );
	}

	function isTemplateAssignedByPlugin() {
		var rec = getRecord();
		if ( ! rec ) {
			return false;
		}
		if ( rec.fse_ta && rec.fse_ta.template_assigned === true ) {
			return true;
		}
		return false;
	}

	function isHeaderFooterOverride() {
		var rec = getRecord();
		return !! (
			rec &&
			rec.fse_ta &&
			( rec.fse_ta.header_override === true || rec.fse_ta.footer_override === true )
		);
	}

	function buildNoticeEl() {
		var cfg = getCfg();
		var wrap = document.createElement( 'div' );
		wrap.className = 'fse-ta-template-ui-notice';
		wrap.setAttribute( MARK, '1' );
		wrap.setAttribute( 'role', 'status' );

		if ( isTemplateAssignedByPlugin() ) {
			var p1 = document.createElement( 'p' );
			var strong1 = document.createElement( 'strong' );
			strong1.textContent = __( 'Assigned by Insight Templates & Elements', 'insight-templates-elements' );
			p1.appendChild( strong1 );
			if ( cfg.settingsUrl && cfg.canManageRules ) {
				p1.appendChild( document.createTextNode( ' ' ) );
				var a1 = document.createElement( 'a' );
				a1.href = cfg.settingsUrl;
				a1.textContent = __( 'Manage template rules', 'insight-templates-elements' );
				p1.appendChild( a1 );
			}
			wrap.appendChild( p1 );
		}

		if ( isHeaderFooterOverride() ) {
			var p2 = document.createElement( 'p' );
			var strong2 = document.createElement( 'strong' );
			strong2.textContent = __( 'Header/footer override active', 'insight-templates-elements' );
			p2.appendChild( strong2 );
			p2.appendChild(
				document.createTextNode(
					' ' +
						__(
							'The front end may show different header or footer template parts than in this preview.',
							'insight-templates-elements'
						)
				)
			);
			if ( cfg.hfSettingsUrl && cfg.canManageRules ) {
				p2.appendChild( document.createTextNode( ' ' ) );
				var a2 = document.createElement( 'a' );
				a2.href = cfg.hfSettingsUrl;
				a2.textContent = __( 'Manage header/footer rules', 'insight-templates-elements' );
				p2.appendChild( a2 );
			}
			wrap.appendChild( p2 );
		}

		return wrap;
	}

	function shouldShowBlockEditorNotice() {
		return isTemplateAssignedByPlugin() || isHeaderFooterOverride();
	}

	function injectIntoSwapModal() {
		if ( ! shouldShowBlockEditorNotice() ) {
			return;
		}
		var root = document.querySelector(
			'.editor-post-template__swap-template-modal .editor-post-template__swap-template-modal-content'
		);
		if ( ! root || root.querySelector( '[' + MARK + '="1"]' ) ) {
			return;
		}
		root.insertBefore( buildNoticeEl(), root.firstChild );
	}

	/**
	 * Template control wrapper class names differ across WP / Gutenberg versions.
	 */
	function injectIntoTemplateDropdown() {
		if ( ! shouldShowBlockEditorNotice() ) {
			return;
		}
		var visited = typeof WeakSet !== 'undefined' ? new WeakSet() : null;
		var selectors = [
			'.editor-post-template__dropdown',
			'.edit-post-post-template__dropdown',
			'.edit-post-template__dropdown',
		];
		selectors.forEach( function ( sel ) {
			document.querySelectorAll( sel ).forEach( function ( pop ) {
				if ( visited ) {
					if ( visited.has( pop ) ) {
						return;
					}
					visited.add( pop );
				}
				if ( pop.querySelector( '[' + MARK + '="1"]' ) ) {
					return;
				}
				var content =
					pop.querySelector( '.components-dropdown__content' ) ||
					pop.querySelector( '.components-dropdown-menu__menu' ) ||
					pop.querySelector( '.components-popover__content' );
				if ( ! content ) {
					return;
				}
				var menu = content.querySelector( '[role="menu"]' );
				if ( menu && menu.parentNode === content ) {
					content.insertBefore( buildNoticeEl(), menu );
				} else {
					content.insertBefore( buildNoticeEl(), content.firstChild );
				}
			} );
		} );
	}

	function scanAndInject() {
		injectIntoSwapModal();
		injectIntoTemplateDropdown();
	}

	var debounceTimer = null;
	function scheduleScan() {
		if ( debounceTimer ) {
			clearTimeout( debounceTimer );
		}
		debounceTimer = setTimeout( function () {
			debounceTimer = null;
			scanAndInject();
		}, 50 );
	}

	if ( typeof MutationObserver !== 'undefined' ) {
		var mo = new MutationObserver( scheduleScan );
		mo.observe( document.body, { childList: true, subtree: true } );
	}

	if ( typeof wp.data.subscribe === 'function' ) {
		wp.data.subscribe( scheduleScan );
	}

	scheduleScan();

	/* Site Editor: use core/notices (DOM injection was removed by React and flickered). */
	function getNoticesDispatch() {
		if ( ! wp.data || ! wp.data.dispatch ) {
			return null;
		}
		try {
			return wp.data.dispatch( 'core/notices' );
		} catch ( e ) {
			return null;
		}
	}

	function getEditedTemplatePartSlug() {
		var cfg = getCfg();
		if ( ! cfg.hfTargetSlugs || ! cfg.hfTargetSlugs.length ) {
			return '';
		}
		var es = wp.data && wp.data.select && wp.data.select( 'core/edit-site' );
		if ( ! es || typeof es.getEditedPostId !== 'function' ) {
			return '';
		}
		var pt = typeof es.getEditedPostType === 'function' ? es.getEditedPostType() : '';
		if ( pt !== 'wp_template_part' ) {
			return '';
		}
		var id = es.getEditedPostId();
		if ( ! id || typeof id !== 'string' ) {
			return '';
		}
		var parts = id.split( '//' );
		return parts.length > 1 ? parts[ parts.length - 1 ] : '';
	}

	function slugInHfTargets( slug ) {
		var cfg = getCfg();
		var slugs = cfg.hfTargetSlugs || [];
		for ( var i = 0; i < slugs.length; i++ ) {
			if ( slugs[ i ] === slug ) {
				return true;
			}
		}
		return false;
	}

	function buildSiteEditorNoticeText() {
		if ( slugInHfTargets( getEditedTemplatePartSlug() ) ) {
			return __(
				'This template part is used as a header or footer override by Insight Templates & Elements. The site front end may swap parts based on your rules.',
				'insight-templates-elements'
			);
		}
		return '';
	}

	function syncSiteEditorNotice() {
		var dispatch = getNoticesDispatch();
		if ( ! dispatch || typeof dispatch.createNotice !== 'function' ) {
			return;
		}
		var es = wp.data.select( 'core/edit-site' );
		if ( ! es ) {
			if ( typeof dispatch.removeNotice === 'function' ) {
				dispatch.removeNotice( SITE_NOTICE_ID );
			}
			lastSiteNoticeText = '';
			return;
		}

		var cfg = getCfg();
		var show = slugInHfTargets( getEditedTemplatePartSlug() );
		if ( ! show ) {
			if ( typeof dispatch.removeNotice === 'function' ) {
				dispatch.removeNotice( SITE_NOTICE_ID );
			}
			lastSiteNoticeText = '';
			return;
		}

		var text = buildSiteEditorNoticeText();
		if ( ! text ) {
			return;
		}
		if ( text === lastSiteNoticeText ) {
			return;
		}
		lastSiteNoticeText = text;

		if ( typeof dispatch.removeNotice === 'function' ) {
			dispatch.removeNotice( SITE_NOTICE_ID );
		}

		var actions = [];
		if ( cfg.hfSettingsUrl && cfg.canManageRules ) {
			actions.push( {
				label: __( 'Open header/footer rules', 'insight-templates-elements' ),
				onClick: function () {
					window.location.href = cfg.hfSettingsUrl;
				},
			} );
		}

		dispatch.createNotice( 'info', text, {
			id: SITE_NOTICE_ID,
			isDismissible: true,
			actions: actions,
		} );
	}

	function scheduleSiteEditorNotice() {
		if ( siteNoticeTimer ) {
			clearTimeout( siteNoticeTimer );
		}
		siteNoticeTimer = setTimeout( function () {
			siteNoticeTimer = null;
			syncSiteEditorNotice();
		}, 150 );
	}

	if ( typeof wp.data.subscribe === 'function' ) {
		wp.data.subscribe( function () {
			scheduleSiteEditorNotice();
		} );
	}
	setTimeout( scheduleSiteEditorNotice, 300 );
} )();
