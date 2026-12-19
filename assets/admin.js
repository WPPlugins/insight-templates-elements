(function () {
	'use strict';

	/**
	 * wp_localize_script maakt van associatieve PHP-arrays JSON-objecten → geen Array/forEach.
	 */
	function listify(v) {
		if (!v) {
			return [];
		}
		if (Array.isArray(v)) {
			return v;
		}
		if (typeof v === 'object') {
			return Object.keys(v).map(function (k) {
				return v[k];
			});
		}
		return [];
	}

	var data = window.fseTaAdmin || {};
	data.postTypes = listify(data.postTypes);
	data.taxonomies = listify(data.taxonomies);
	data.templates = listify(data.templates);
	data.rules = Array.isArray(data.rules) ? data.rules : listify(data.rules);
	var i18n = data.i18n || {};
	var types = i18n.types || {};
	var tier = data.tier || {};
	var isPro = !!tier.isPro;
	var unlimited = !!tier.unlimited || isPro;
	// Empty freeRuleTypes means locked. Free must pass freeRuleTypes explicitly — do not invent defaults.
	var freeRuleTypes = listify(tier.freeRuleTypes);
	var freePostTypes = listify(tier.freePostTypes);
	var maxFreeRules = parseInt(tier.maxRules, 10);
	if (isNaN(maxFreeRules) || maxFreeRules < 0) {
		maxFreeRules = 0;
	}

	function ruleTypeIsFree(type) {
		return isPro || freeRuleTypes.indexOf(type) !== -1;
	}

	function countEnabledRulesExcept(skipIndex) {
		var n = 0;
		(data.rules || []).forEach(function (r, i) {
			if (i !== skipIndex && r && r.enabled) {
				n += 1;
			}
		});
		return n;
	}

	function el(tag, props, children) {
		var node = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				if (k === 'className') {
					node.className = props[k];
				} else if (k === 'htmlFor') {
					node.htmlFor = props[k];
				} else if (k === 'draggable') {
					node.draggable = props[k] === true || props[k] === 'true';
				} else if (k === 'checked' || k === 'disabled' || k === 'selected') {
					node[k] = props[k];
				} else if (k.slice(0, 2) === 'on' && typeof props[k] === 'function') {
					node.addEventListener(k.slice(2).toLowerCase(), props[k]);
				} else if (k === 'value' && tag === 'textarea') {
					node.value = props[k];
				} else if (k === 'value') {
					node.value = props[k];
				} else {
					node.setAttribute(k, props[k]);
				}
			});
		}
		(children || []).forEach(function (c) {
			if (typeof c === 'string') {
				node.appendChild(document.createTextNode(c));
			} else if (c) {
				node.appendChild(c);
			}
		});
		return node;
	}

	function defaultRule() {
		return {
			rule_type: 'post_ids',
			template_slug: '',
			enabled: true,
			post_type: 'page',
			post_ids: '',
			term_ids: '',
			taxonomy: '',
			exclude_post_ids: '',
			exclude_taxonomy: '',
			exclude_term_ids: '',
			visible_for: '',
		};
	}

	function normalizeRule(r) {
		var d = defaultRule();
		var out = {};
		Object.keys(d).forEach(function (k) {
			out[k] = r[k] !== undefined && r[k] !== null ? r[k] : d[k];
		});
		out.rule_type = r.rule_type || d.rule_type;
		out.template_slug = r.template_slug !== undefined ? r.template_slug : '';
		out.enabled = r.enabled !== undefined ? !!r.enabled : true;
		if (out.visible_for === 'everyone') {
			out.visible_for = '';
		}
		return out;
	}

	function templateOptionLabel(t) {
		var title = t.title || t.slug || '';
		var note = t.purpose || '';
		if (!note && t.slug) {
			note = '(' + t.slug + ')';
		}
		return note ? title + ' — ' + note : title;
	}

	function helpTextsForRule(rule) {
		var texts = [];
		if (rule.rule_type === 'post_ids' && i18n.freePostIdsHelp) {
			texts.push(i18n.freePostIdsHelp);
		}
		return texts;
	}

	function ruleHelpTip() {
		var blocks = [];
		if (i18n.helpOrder) {
			blocks.push(i18n.helpOrder);
		}
		if (i18n.purposeHint) {
			blocks.push(i18n.purposeHint);
		}
		if (!blocks.length) {
			return null;
		}
		return el('span', { className: 'fse-ta-help-tip' }, [
			el(
				'button',
				{
					type: 'button',
					className: 'fse-ta-help-tip-mark',
					'aria-label': i18n.ruleHelpLabel || 'Rule help',
				},
				['?']
			),
			el(
				'span',
				{ className: 'fse-ta-help-tip-bubble', role: 'tooltip' },
				blocks.map(function (text) {
					return el('span', { className: 'fse-ta-help-tip-block' }, [text]);
				})
			),
		]);
	}

	function bindRulesListDrag(list, rules, saveToInput, redraw) {
		list.addEventListener(
			'dragover',
			function (e) {
				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				var row = e.target.closest('.fse-ta-rule');
				if (!row) {
					return;
				}
				list.querySelectorAll('.fse-ta-rule--drag-over').forEach(function (n) {
					if (n !== row) {
						n.classList.remove('fse-ta-rule--drag-over');
					}
				});
				row.classList.add('fse-ta-rule--drag-over');
			},
			true
		);

		list.addEventListener(
			'dragleave',
			function (e) {
				var row = e.target.closest('.fse-ta-rule');
				if (!row || row.contains(e.relatedTarget)) {
					return;
				}
				row.classList.remove('fse-ta-rule--drag-over');
			},
			true
		);

		list.addEventListener(
			'drop',
			function (e) {
				var row = e.target.closest('.fse-ta-rule');
				if (!row) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();

				var from = parseInt(list.dataset.dragFrom || '', 10);
				if (isNaN(from)) {
					from = parseInt(e.dataTransfer.getData('text/plain'), 10);
				}
				var to = parseInt(row.getAttribute('data-rule-index'), 10);
				list.querySelectorAll('.fse-ta-rule--drag-over').forEach(function (n) {
					n.classList.remove('fse-ta-rule--drag-over');
				});
				list.dataset.dragFrom = '';

				if (isNaN(from) || isNaN(to) || from === to) {
					return;
				}

				var item = rules[from];
				var next = rules.slice();
				next.splice(from, 1);
				next.splice(to, 0, item);
				rules.length = 0;
				next.forEach(function (r) {
					rules.push(r);
				});
				saveToInput();
				redraw();
			},
			true
		);
	}

	function attachRuleDrag(row, index, list) {
		var handle = el(
			'span',
			{
				className: 'fse-ta-drag-handle',
				title: i18n.dragHandle || 'Drag to reorder',
				role: 'button',
				tabindex: '0',
				'aria-label': i18n.dragHandle || 'Drag to reorder',
			},
			[el('span', { className: 'dashicons dashicons-menu', 'aria-hidden': 'true' })]
		);
		handle.draggable = true;

		handle.addEventListener('dragstart', function (e) {
			e.stopPropagation();
			list.dataset.dragFrom = String(index);
			e.dataTransfer.setData('text/plain', String(index));
			e.dataTransfer.effectAllowed = 'move';
			row.classList.add('fse-ta-rule--dragging');
		});
		handle.addEventListener('dragend', function () {
			list.dataset.dragFrom = '';
			row.classList.remove('fse-ta-rule--dragging');
			list.querySelectorAll('.fse-ta-rule--drag-over').forEach(function (n) {
				n.classList.remove('fse-ta-rule--drag-over');
			});
		});

		return handle;
	}

	function render(root) {
		var rules = Array.isArray(data.rules) ? data.rules.map(normalizeRule) : [];
		if (!rules.length) {
			rules.push(defaultRule());
		}
		data.rules = rules;

		function saveToInput() {
			var input = document.getElementById('fse-ta-rules-input');
			if (input) {
				input.value = JSON.stringify(rules);
			}
		}

		function redraw() {
			root.innerHTML = '';

			var tplList = data.templates || [];
			if (!tplList.length && i18n.noTemplates) {
				root.appendChild(
					el('div', { className: 'notice notice-warning inline', style: 'max-width:920px;' }, [
						el('p', { style: 'margin:0.5em 0;' }, [i18n.noTemplates]),
					])
				);
			}

			var list = el('div', { className: 'fse-ta-rules', id: 'fse-ta-rules-list' });
			bindRulesListDrag(list, rules, saveToInput, redraw);

			rules.forEach(function (rule, index) {
				rule = normalizeRule(rule);
				rules[index] = rule;

				var row = el('div', {
					className: 'fse-ta-rule card',
					style: 'max-width:920px;margin-bottom:12px;padding:12px;border:1px solid #c3c4c7;background:#fff;',
					'data-rule-index': String(index),
				});

				var head = el('div', { className: 'fse-ta-rule-head fse-ta-template-rule-top' });
				head.appendChild(attachRuleDrag(row, index, list));

				head.appendChild(
					el('label', {}, [
						el('input', {
							type: 'checkbox',
							checked: !!rule.enabled,
							onchange: function () {
								if (!unlimited && this.checked && countEnabledRulesExcept(index) >= maxFreeRules) {
									this.checked = false;
									window.alert(i18n.freeMaxRulesReached || 'Rule limit reached.');
									return;
								}
								rule.enabled = this.checked;
								saveToInput();
							},
						}),
						' ' + (i18n.enabled || 'Enabled'),
					])
				);

				var typeSel = el('select', {
					onchange: function () {
						if (!ruleTypeIsFree(this.value)) {
							this.value = rule.rule_type;
							return;
						}
						rule.rule_type = this.value;
						if (rule.rule_type === 'post_type') {
							if (freePostTypes.indexOf(rule.post_type) === -1) {
								rule.post_type = freePostTypes[0] || 'page';
							}
							rule.exclude_post_ids = '';
							rule.exclude_taxonomy = '';
							rule.exclude_term_ids = '';
							rule.visible_for = '';
						}
						saveToInput();
						redraw();
					},
				});
				Object.keys(types).forEach(function (k) {
					if (!ruleTypeIsFree(k)) {
						return;
					}
					typeSel.appendChild(
						el(
							'option',
							{
								value: k,
								selected: rule.rule_type === k,
							},
							[types[k] || k]
						)
					);
				});
				var typeChoice = el('span', { className: 'fse-ta-rule-type-choice' });
				var typeLabel = el('label', { className: 'fse-ta-rule-type-label' }, [(i18n.ruleType || 'Rule type') + ': ', typeSel]);
				var typeTip = ruleHelpTip();
				if (typeTip) {
					typeLabel.appendChild(typeTip);
				}
				typeChoice.appendChild(typeLabel);
				if (i18n.freePostTypeHelp) {
					typeChoice.appendChild(el('span', { className: 'fse-ta-rule-type-note' }, [i18n.freePostTypeHelp]));
				}
				head.appendChild(typeChoice);

				var templateControl;
				if (tplList.length) {
					var tplSel = el('select', {
						onchange: function () {
							rule.template_slug = this.value;
							saveToInput();
						},
					});
					tplSel.appendChild(el('option', { value: '' }, [i18n.selectTemplate || '']));
					var foundSlug = false;
					tplList.forEach(function (t) {
						if (t.slug === rule.template_slug) {
							foundSlug = true;
						}
						tplSel.appendChild(
							el('option', { value: t.slug, selected: rule.template_slug === t.slug }, [templateOptionLabel(t)])
						);
					});
					if (rule.template_slug && !foundSlug) {
						tplSel.appendChild(
							el('option', { value: rule.template_slug, selected: true }, [
								rule.template_slug + ' (' + (i18n.templateManual || 'manual') + ')',
							])
						);
					}
					templateControl = tplSel;
				} else {
					templateControl = el('input', {
						type: 'text',
						className: 'regular-text fse-ta-field',
						value: rule.template_slug || '',
						placeholder: 'single',
						oninput: function () {
							rule.template_slug = this.value.trim();
							saveToInput();
						},
					});
				}

				var actions = el('span', { className: 'fse-ta-rule-actions' });
				actions.appendChild(
					el(
						'button',
						{
							type: 'button',
							className: 'button',
							onclick: function () {
								var copy = JSON.parse(JSON.stringify(normalizeRule(rule)));
								rules.splice(index + 1, 0, copy);
								saveToInput();
								redraw();
							},
						},
						[i18n.duplicate || 'Duplicate']
					)
				);
				actions.appendChild(
					el(
						'button',
						{
							type: 'button',
							className: 'button',
							onclick: function () {
								rules.splice(index, 1);
								if (!rules.length) {
									rules.push(defaultRule());
								}
								saveToInput();
								redraw();
							},
						},
						[i18n.remove || 'Remove']
					)
				);
				head.appendChild(actions);

				row.appendChild(head);

				var body = el('div', { className: 'fse-ta-rule-body fse-ta-template-rule-fields' });
				body.appendChild(
					el('label', { className: 'fse-ta-template-field' }, [i18n.template || 'Template', templateControl])
				);
				if (!tplList.length && i18n.templateManualHelp) {
					body.appendChild(el('p', { className: 'description' }, [i18n.templateManualHelp]));
				}

				if (rule.rule_type === 'post_type') {
					var ptSel = el('select', {
						onchange: function () {
							rule.post_type = this.value;
							saveToInput();
						},
					});
					(data.postTypes || []).forEach(function (pt) {
						if (freePostTypes.indexOf(pt.name) === -1) {
							return;
						}
						ptSel.appendChild(
							el(
								'option',
								{
									value: pt.name,
									selected: rule.post_type === pt.name,
								},
								[pt.label + ' (' + pt.name + ')']
							)
						);
					});
					body.appendChild(el('label', { className: 'fse-ta-template-field' }, [i18n.postType || 'Post type', ptSel]));
				}

				if (rule.rule_type === 'post_ids') {
					body.appendChild(el('label', { className: 'screen-reader-text' }, [i18n.postIds || 'IDs']));
					body.appendChild(
						el('textarea', {
							className: 'fse-ta-field',
							rows: 2,
							placeholder: '12, 34, 56',
							value: rule.post_ids || '',
							oninput: function () {
								rule.post_ids = this.value;
								saveToInput();
							},
						})
					);
				}

				var helpTexts = helpTextsForRule(rule).filter(function (text) {
					return !!text;
				});
				var main = el('div', {
					className: helpTexts.length ? 'fse-ta-template-rule-main' : 'fse-ta-template-rule-main fse-ta-template-rule-main--solo',
				});
				main.appendChild(body);
				if (helpTexts.length) {
					var helpCol = el('div', { className: 'fse-ta-template-rule-help' });
					helpTexts.forEach(function (text) {
						helpCol.appendChild(el('p', { className: 'description' }, [text]));
					});
					main.appendChild(helpCol);
				}
				row.appendChild(main);
				list.appendChild(row);
			});

			root.appendChild(list);

			var atEnabledLimit = !unlimited && countEnabledRulesExcept(-1) >= maxFreeRules;
			root.appendChild(
				el(
					'p',
					{},
					[
						el(
							'button',
							{
								type: 'button',
								className: 'button',
								disabled: atEnabledLimit,
								title: atEnabledLimit ? i18n.freeMaxRulesReached || '' : '',
								onclick: function () {
									if (!unlimited && countEnabledRulesExcept(-1) >= maxFreeRules) {
										window.alert(i18n.freeMaxRulesReached || 'Rule limit reached.');
										return;
									}
									var next = defaultRule();
									if (!unlimited && countEnabledRulesExcept(-1) >= maxFreeRules) {
										next.enabled = false;
									}
									rules.push(next);
									saveToInput();
									redraw();
								},
							},
							[i18n.addRule || 'Add rule']
						),
					]
				)
			);

			saveToInput();
		}

		var form = document.getElementById('fse-ta-form');
		if (form) {
			form.addEventListener('submit', function () {
				saveToInput();
			});
		}

		redraw();
	}

	function initDocDialogs() {
		var about = document.getElementById('fse-ta-dialog-about');
		var license = document.getElementById('fse-ta-dialog-license');
		var linkAbout = document.getElementById('fse-ta-link-about');
		var linkLicense = document.getElementById('fse-ta-link-license');
		function openDlg(dlg) {
			if (dlg && typeof dlg.showModal === 'function') {
				dlg.showModal();
			}
		}
		if (linkAbout) {
			linkAbout.addEventListener('click', function (e) {
				e.preventDefault();
				openDlg(about);
			});
		}
		if (linkLicense) {
			linkLicense.addEventListener('click', function (e) {
				e.preventDefault();
				openDlg(license);
			});
		}
		[about, license].forEach(function (dlg) {
			if (!dlg) {
				return;
			}
			dlg.querySelectorAll('[data-fse-ta-close-dialog]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					dlg.close();
				});
			});
			dlg.addEventListener('click', function (e) {
				if (e.target === dlg) {
					dlg.close();
				}
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var mount = document.getElementById('fse-ta-app');
		if (mount) {
			render(mount);
		}
		initDocDialogs();
		initEnglishFilePickers();
		initModePanels();
	});

	function initModePanels() {
		var radios = document.querySelectorAll('input[data-fse-ta-mode-group]');
		if (!radios.length) {
			return;
		}
		var groups = {};
		radios.forEach(function (radio) {
			var g = radio.getAttribute('data-fse-ta-mode-group');
			if (!g) {
				return;
			}
			if (!groups[g]) {
				groups[g] = [];
			}
			groups[g].push(radio);
		});
		Object.keys(groups).forEach(function (g) {
			function sync() {
				var mode = groups[g].length ? groups[g][0].value : '';
				groups[g].forEach(function (r) {
					if (r.checked) {
						mode = r.value;
					}
				});
				document.querySelectorAll('[data-fse-ta-mode-panel="' + g + '"]').forEach(function (panel) {
					var val = panel.getAttribute('data-fse-ta-mode-value');
					panel.hidden = val !== mode;
				});
			}
			groups[g].forEach(function (r) {
				r.addEventListener('change', sync);
			});
			sync();
		});
	}

	function initEnglishFilePickers() {
		document.querySelectorAll('.fse-ta-file-picker').forEach(function (wrap) {
			var input = wrap.querySelector('.fse-ta-file-picker__input');
			var btn = wrap.querySelector('.fse-ta-file-picker__btn');
			var nameEl = wrap.querySelector('.fse-ta-file-picker__name');
			if (!input || !btn || !nameEl) {
				return;
			}
			var emptyLabel = nameEl.getAttribute('data-empty') || 'No file chosen';
			btn.addEventListener('click', function () {
				if (input.disabled) {
					return;
				}
				input.click();
			});
			input.addEventListener('change', function () {
				if (input.files && input.files.length) {
					nameEl.textContent = input.files[0].name;
				} else {
					nameEl.textContent = emptyLabel;
				}
			});
		});
	}
})();
