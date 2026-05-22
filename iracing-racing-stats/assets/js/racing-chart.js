( function () {
	'use strict';

	function initCharts() {
		var charts = window.iRacingCharts;
		if ( ! charts || ! charts.length ) {
			return;
		}

		charts.forEach( function ( chart ) {
			var canvas = document.getElementById( chart.id );
			if ( ! canvas || ! chart.data || ! chart.data.length ) {
				return;
			}

			var dataLength       = chart.data.length;
			var pointRadius      = dataLength > 80 ? 0 : 3;
			var pointHoverRadius = dataLength > 80 ? 3 : 5;
			var today            = new Date().toISOString().slice( 0, 10 );

			new Chart( canvas, {
				type: 'line',
				data: {
					datasets: [
						{
							label: 'iRating',
							data: chart.data,
							borderColor: '#4a9eff',
							backgroundColor: 'rgba(74, 158, 255, 0.08)',
							borderWidth: 2,
							pointRadius: pointRadius,
							pointHoverRadius: pointHoverRadius,
							pointBackgroundColor: '#4a9eff',
							tension: 0.3,
							fill: true,
						},
					],
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					parsing: {
						xAxisKey: 'x',
						yAxisKey: 'y',
					},
					interaction: {
						mode: 'index',
						intersect: false,
					},
					plugins: {
						legend: {
							display: false,
						},
						tooltip: {
							backgroundColor: '#1a1e27',
							borderColor: '#2a2f3b',
							borderWidth: 1,
							titleColor: '#8b95a5',
							bodyColor: '#e8eaed',
							callbacks: {
								label: function ( ctx ) {
									return ' ' + ctx.parsed.y.toLocaleString() + ' iR';
								},
							},
						},
					},
					scales: {
						x: {
							type: 'time',
							max: today,
							time: {
								tooltipFormat: 'MMM d, yyyy',
								displayFormats: {
									day:   'MMM d',
									month: 'MMM yyyy',
									year:  'yyyy',
								},
							},
							adapters: {
								date: { locale: 'en-US' },
							},
							grid: {
								color: '#1e2330',
							},
							ticks: {
								color: '#8b95a5',
								font: { size: 11 },
								maxTicksLimit: 8,
								maxRotation: 0,
								autoSkip: true,
							},
						},
						y: {
							grid: {
								color: '#1e2330',
							},
							ticks: {
								color: '#8b95a5',
								font: { size: 11 },
								callback: function ( value ) {
									return value.toLocaleString();
								},
							},
						},
					},
				},
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initCharts );
	} else {
		initCharts();
	}
} )();
