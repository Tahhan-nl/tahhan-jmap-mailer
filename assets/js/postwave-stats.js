/**
 * Tahhan JMAP Mailer — Stats dashboard (v1.5.0)
 * Native canvas chart, no external libraries.
 */
( function () {
	'use strict';

	var container = document.getElementById( 'pw-stats-root' );
	if ( ! container ) { return; }

	var config  = window.postwave       || {};
	var ajaxUrl = config.ajax_url       || '';
	var nonce   = config.stats_nonce    || '';

	// ── Render skeleton ──────────────────────────────────────────────────────

	container.innerHTML =
		'<div class="pw-stats-loading" id="pw-stats-loading">' +
			'<svg class="pw-spin" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>' +
			'<span>Statistieken laden…</span>' +
		'</div>' +
		'<div id="pw-stats-body" style="display:none;"></div>';

	// ── Fetch ─────────────────────────────────────────────────────────────────

	var fd = new FormData();
	fd.append( 'action', 'postwave_get_stats' );
	fd.append( 'nonce', nonce );

	fetch( ajaxUrl, { method: 'POST', body: fd } )
		.then( function( r ) { return r.json(); } )
		.then( function( json ) {
			if ( ! json.success ) { throw new Error( json.data && json.data.message ? json.data.message : 'Fout bij laden.' ); }
			render( json.data );
		} )
		.catch( function( err ) {
			document.getElementById( 'pw-stats-loading' ).innerHTML =
				'<span style="color:var(--pw-red);">⚠ ' + err.message + '</span>';
		} );

	// ── Render ────────────────────────────────────────────────────────────────

	function render( d ) {
		var body = document.getElementById( 'pw-stats-body' );

		var failPct7d = d.sent_week + d.failed_week > 0
			? Math.round( 100 * d.failed_week / ( d.sent_week + d.failed_week ) )
			: 0;

		body.innerHTML =
			kpiRow( d ) +
			'<div class="pw-stats-chart-wrap">' +
				'<div class="pw-stats-section-title">Verzonden &amp; mislukt — afgelopen 14 dagen</div>' +
				'<canvas id="pw-stats-canvas" height="160"></canvas>' +
				'<div class="pw-stats-chart-legend">' +
					'<span class="pw-stats-legend-item pw-stats-legend-sent">Verzonden</span>' +
					'<span class="pw-stats-legend-item pw-stats-legend-failed">Mislukt</span>' +
				'</div>' +
			'</div>' +
			breakdownTables( d );

		document.getElementById( 'pw-stats-loading' ).style.display = 'none';
		body.style.display = '';

		drawChart( d.chart || [] );
	}

	// ── KPI row ───────────────────────────────────────────────────────────────

	function kpiRow( d ) {
		var openLabel = d.open_rate + '%';
		var openSub   = 'Laatste 30 dagen';

		return '<div class="pw-stats-kpi-row">' +
			kpi( d.sent_today,   'Vandaag verzonden',  'dag',          'accent' ) +
			kpi( d.failed_today, 'Vandaag mislukt',    '',             d.failed_today > 0 ? 'red' : 'neutral' ) +
			kpi( d.sent_month,   'Verzonden (30d)',    '30 dagen',     'accent' ) +
			kpi( openLabel,      'Open rate (30d)',    openSub,        'green' ) +
			kpi( d.total,        'Totaal in log',      '',             'neutral' ) +
		'</div>';
	}

	function kpi( value, label, sub, color ) {
		var cls = 'pw-stats-kpi pw-stats-kpi--' + ( color || 'neutral' );
		return '<div class="' + cls + '">' +
			'<div class="pw-stats-kpi-value">' + value + '</div>' +
			'<div class="pw-stats-kpi-label">' + label + '</div>' +
			( sub ? '<div class="pw-stats-kpi-sub">' + sub + '</div>' : '' ) +
		'</div>';
	}

	// ── Chart ─────────────────────────────────────────────────────────────────

	function drawChart( data ) {
		var canvas = document.getElementById( 'pw-stats-canvas' );
		if ( ! canvas || ! canvas.getContext ) { return; }

		// Match parent width.
		canvas.width = canvas.parentNode.offsetWidth || 600;
		var w   = canvas.width;
		var h   = canvas.height;
		var ctx = canvas.getContext( '2d' );

		if ( ! data || data.length === 0 ) {
			ctx.fillStyle = '#9ca3af';
			ctx.font      = '13px sans-serif';
			ctx.textAlign = 'center';
			ctx.fillText( 'Geen gegevens', w / 2, h / 2 );
			return;
		}

		var pad   = { top: 16, right: 16, bottom: 32, left: 36 };
		var cw    = w - pad.left - pad.right;
		var ch    = h - pad.top  - pad.bottom;

		var maxVal = 0;
		data.forEach( function( p ) {
			maxVal = Math.max( maxVal, p.sent, p.failed );
		} );
		if ( maxVal === 0 ) { maxVal = 1; }

		function xPos( i ) { return pad.left + ( i / ( data.length - 1 ) ) * cw; }
		function yPos( v ) { return pad.top  + ch - ( v / maxVal ) * ch; }

		// Grid lines.
		ctx.strokeStyle = '#e5e7eb';
		ctx.lineWidth   = 1;
		for ( var g = 0; g <= 4; g++ ) {
			var gy = pad.top + ( g / 4 ) * ch;
			ctx.beginPath();
			ctx.moveTo( pad.left, gy );
			ctx.lineTo( w - pad.right, gy );
			ctx.stroke();
		}

		// Y-axis labels.
		ctx.fillStyle  = '#9ca3af';
		ctx.font       = '10px sans-serif';
		ctx.textAlign  = 'right';
		for ( var y = 0; y <= 4; y++ ) {
			var yv = Math.round( maxVal * ( 1 - y / 4 ) );
			ctx.fillText( yv, pad.left - 4, pad.top + ( y / 4 ) * ch + 4 );
		}

		// X-axis labels (every other day).
		ctx.textAlign = 'center';
		data.forEach( function( p, i ) {
			if ( i % 2 !== 0 ) { return; }
			var d2 = p.date.slice( 5 );  // MM-DD
			ctx.fillText( d2, xPos( i ), h - 6 );
		} );

		// Draw line helper.
		function drawLine( values, color ) {
			ctx.beginPath();
			ctx.strokeStyle = color;
			ctx.lineWidth   = 2;
			ctx.lineJoin    = 'round';
			values.forEach( function( v, i ) {
				var x = xPos( i );
				var y = yPos( v );
				i === 0 ? ctx.moveTo( x, y ) : ctx.lineTo( x, y );
			} );
			ctx.stroke();

			// Dots.
			ctx.fillStyle = color;
			values.forEach( function( v, i ) {
				ctx.beginPath();
				ctx.arc( xPos( i ), yPos( v ), 3, 0, Math.PI * 2 );
				ctx.fill();
			} );
		}

		drawLine( data.map( function( p ) { return p.sent; } ),   '#6366f1' );
		drawLine( data.map( function( p ) { return p.failed; } ), '#d63638' );

		// Hover tooltip.
		canvas.addEventListener( 'mousemove', function( e ) {
			var rect = canvas.getBoundingClientRect();
			var mx   = e.clientX - rect.left;

			var closest = -1;
			var minDist = Infinity;
			data.forEach( function( p, i ) {
				var dist = Math.abs( xPos( i ) - mx );
				if ( dist < minDist ) { minDist = dist; closest = i; }
			} );

			if ( closest < 0 || minDist > 20 ) { return; }

			var tip = canvas.parentNode.querySelector( '.pw-stats-tooltip' );
			if ( ! tip ) {
				tip = document.createElement( 'div' );
				tip.className = 'pw-stats-tooltip';
				canvas.parentNode.appendChild( tip );
			}

			var p  = data[ closest ];
			tip.innerHTML = '<strong>' + p.date + '</strong><br>' +
				'<span style="color:#6366f1">■</span> Verzonden: ' + p.sent + '<br>' +
				'<span style="color:#d63638">■</span> Mislukt: ' + p.failed;
			tip.style.left    = ( xPos( closest ) + pad.left + 8 ) + 'px';
			tip.style.top     = ( pad.top ) + 'px';
			tip.style.display = 'block';
		} );

		canvas.addEventListener( 'mouseleave', function() {
			var tip = canvas.parentNode.querySelector( '.pw-stats-tooltip' );
			if ( tip ) { tip.style.display = 'none'; }
		} );
	}

	// ── Breakdown tables ──────────────────────────────────────────────────────

	function breakdownTables( d ) {
		return '<div class="pw-stats-breakdown-row">' +
			breakdownTable(
				'Per account (30d)',
				d.per_account || [],
				'account_id'
			) +
			breakdownTable(
				'Per routing-regel (30d)',
				d.per_rule || [],
				'routed_to'
			) +
		'</div>';
	}

	function breakdownTable( title, rows, keyField ) {
		if ( ! rows.length ) {
			return '<div class="pw-stats-breakdown">' +
				'<div class="pw-stats-section-title">' + title + '</div>' +
				'<p class="pw-stats-empty">Geen gegevens beschikbaar.</p>' +
			'</div>';
		}

		var html = '<div class="pw-stats-breakdown">' +
			'<div class="pw-stats-section-title">' + title + '</div>' +
			'<table class="pw-stats-table"><thead><tr>' +
			'<th>ID</th><th>Verzonden</th><th>Mislukt</th><th>Totaal</th>' +
			'</tr></thead><tbody>';

		rows.forEach( function( r ) {
			var total  = ( parseInt( r.sent, 10 ) || 0 ) + ( parseInt( r.failed, 10 ) || 0 );
			var failed = parseInt( r.failed, 10 ) || 0;
			var cls    = failed > 0 ? ' class="pw-stats-row-warn"' : '';
			html += '<tr' + cls + '>' +
				'<td><code>' + escHtml( r[ keyField ] || '—' ) + '</code></td>' +
				'<td>' + ( parseInt( r.sent, 10 ) || 0 ) + '</td>' +
				'<td>' + failed + '</td>' +
				'<td>' + total + '</td>' +
			'</tr>';
		} );

		html += '</tbody></table></div>';
		return html;
	}

	function escHtml( s ) {
		return String( s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

} )();
