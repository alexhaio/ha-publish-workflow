(function () {
	'use strict';

	var data = window.haPwSettingsData || {};
	var i18n = data.i18n || {};
	var termGroups = Array.isArray(data.termGroups) ? data.termGroups : [];
	var capabilityGroups = Array.isArray(data.capabilityGroups) ? data.capabilityGroups : [];

	var activeCombobox = null;

	function closeAllComboboxes(except) {
		document.querySelectorAll('.ha-pw-combobox.is-open').forEach(function (box) {
			if (box !== except) {
				box.classList.remove('is-open');
				var trigger = box.querySelector('.ha-pw-combobox-trigger');
				if (trigger) {
					trigger.setAttribute('aria-expanded', 'false');
				}
			}
		});
		if (!except) {
			activeCombobox = null;
		}
	}

	function findItemByValue(groups, value) {
		var strVal = String(value);
		for (var g = 0; g < groups.length; g++) {
			var items = groups[g].items || [];
			for (var i = 0; i < items.length; i++) {
				if (String(items[i].value) === strVal) {
					return items[i];
				}
			}
		}
		return null;
	}

	function createCombobox(container, groups, placeholder, searchPlaceholder) {
		var hiddenInput = container.querySelector('input[type="hidden"]');
		if (!hiddenInput) {
			return;
		}

		var currentValue = hiddenInput.value || '';
		var highlightedIndex = -1;
		var visibleOptions = [];

		var box = document.createElement('div');
		box.className = 'ha-pw-combobox';

		var trigger = document.createElement('button');
		trigger.type = 'button';
		trigger.className = 'ha-pw-combobox-trigger';
		trigger.setAttribute('aria-haspopup', 'listbox');
		trigger.setAttribute('aria-expanded', 'false');

		var labelSpan = document.createElement('span');
		labelSpan.className = 'ha-pw-combobox-label';

		var iconsSpan = document.createElement('span');
		iconsSpan.className = 'ha-pw-combobox-icons';

		var clearBtn = document.createElement('span');
		clearBtn.className = 'ha-pw-combobox-clear';
		clearBtn.setAttribute('role', 'button');
		clearBtn.setAttribute('tabindex', '-1');
		clearBtn.setAttribute('title', i18n.clearSelection || 'Clear');
		clearBtn.textContent = '×';

		var arrowSpan = document.createElement('span');
		arrowSpan.className = 'ha-pw-combobox-arrow';
		arrowSpan.textContent = '▼';

		iconsSpan.appendChild(clearBtn);
		iconsSpan.appendChild(arrowSpan);
		trigger.appendChild(labelSpan);
		trigger.appendChild(iconsSpan);

		var panel = document.createElement('div');
		panel.className = 'ha-pw-combobox-panel';

		var searchWrap = document.createElement('div');
		searchWrap.className = 'ha-pw-combobox-search-wrap';

		var searchInput = document.createElement('input');
		searchInput.type = 'search';
		searchInput.className = 'ha-pw-combobox-search';
		searchInput.placeholder = searchPlaceholder;
		searchInput.setAttribute('autocomplete', 'off');
		searchWrap.appendChild(searchInput);

		var list = document.createElement('ul');
		list.className = 'ha-pw-combobox-list';
		list.setAttribute('role', 'listbox');

		panel.appendChild(searchWrap);
		panel.appendChild(list);

		box.appendChild(trigger);
		box.appendChild(panel);
		container.appendChild(box);

		function updateTriggerLabel() {
			var item = currentValue ? findItemByValue(groups, currentValue) : null;
			if (item) {
				labelSpan.textContent = item.label + (item.meta ? ' (' + item.meta + ')' : '');
				labelSpan.classList.remove('is-placeholder');
				clearBtn.style.display = 'inline-flex';
			} else if (currentValue) {
				labelSpan.textContent = 'ID ' + currentValue;
				labelSpan.classList.remove('is-placeholder');
				clearBtn.style.display = 'inline-flex';
			} else {
				labelSpan.textContent = placeholder;
				labelSpan.classList.add('is-placeholder');
				clearBtn.style.display = 'none';
			}
		}

		function setValue(newVal) {
			currentValue = String(newVal || '');
			hiddenInput.value = currentValue;
			box.classList.remove('has-error');
			var errEl = container.querySelector('.ha-pw-validation-error');
			if (errEl) {
				errEl.remove();
			}
			updateTriggerLabel();
		}

		function setHighlight(idx) {
			visibleOptions.forEach(function (opt) {
				opt.classList.remove('is-active');
			});
			if (idx >= 0 && idx < visibleOptions.length) {
				highlightedIndex = idx;
				visibleOptions[idx].classList.add('is-active');
				visibleOptions[idx].scrollIntoView({ block: 'nearest' });
			} else {
				highlightedIndex = -1;
			}
		}

		function renderList(filterText) {
			var query = (filterText || '').trim().toLowerCase();
			list.innerHTML = '';
			visibleOptions = [];
			highlightedIndex = -1;

			var totalMatches = 0;

			groups.forEach(function (group) {
				var items = group.items || [];
				var matched = [];

				items.forEach(function (item) {
					var haystack = (
						(item.label || '') + ' ' +
						(item.value || '') + ' ' +
						(item.meta || '') + ' ' +
						(group.label || '')
					).toLowerCase();

					if (!query || haystack.indexOf(query) !== -1) {
						matched.push(item);
					}
				});

				if (matched.length === 0) {
					return;
				}

				if (group.label) {
					var groupEl = document.createElement('li');
					groupEl.className = 'ha-pw-combobox-group';
					groupEl.textContent = group.label;
					list.appendChild(groupEl);
				}

				matched.forEach(function (item) {
					totalMatches++;
					var optEl = document.createElement('li');
					optEl.className = 'ha-pw-combobox-option';
					optEl.setAttribute('role', 'option');
					optEl.setAttribute('data-value', String(item.value));

					if (String(item.value) === String(currentValue)) {
						optEl.classList.add('is-selected');
						optEl.setAttribute('aria-selected', 'true');
					}

					var textSpan = document.createElement('span');
					textSpan.textContent = item.label;
					optEl.appendChild(textSpan);

					if (item.meta) {
						var metaSpan = document.createElement('span');
						metaSpan.className = 'ha-pw-combobox-meta';
						metaSpan.textContent = item.meta;
						optEl.appendChild(metaSpan);
					}

					optEl.addEventListener('click', function (e) {
						e.stopPropagation();
						setValue(item.value);
						closeAllComboboxes();
						trigger.focus();
					});

					list.appendChild(optEl);
					visibleOptions.push(optEl);
				});
			});

			if (totalMatches === 0) {
				var emptyEl = document.createElement('li');
				emptyEl.className = 'ha-pw-combobox-empty';
				emptyEl.textContent = i18n.noMatches || 'No matches found.';
				list.appendChild(emptyEl);
			}
		}

		function openPanel() {
			closeAllComboboxes(box);
			box.classList.add('is-open');
			trigger.setAttribute('aria-expanded', 'true');
			activeCombobox = box;
			searchInput.value = '';
			renderList('');
			window.setTimeout(function () {
				searchInput.focus();
			}, 10);
		}

		trigger.addEventListener('click', function (e) {
			if (e.target === clearBtn) {
				e.stopPropagation();
				setValue('');
				return;
			}
			e.stopPropagation();
			if (box.classList.contains('is-open')) {
				closeAllComboboxes();
			} else {
				openPanel();
			}
		});

		clearBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			setValue('');
		});

		searchInput.addEventListener('input', function () {
			renderList(this.value);
		});

		searchInput.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				if (visibleOptions.length > 0) {
					setHighlight((highlightedIndex + 1) % visibleOptions.length);
				}
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				if (visibleOptions.length > 0) {
					setHighlight(highlightedIndex <= 0 ? visibleOptions.length - 1 : highlightedIndex - 1);
				}
			} else if (e.key === 'Enter') {
				e.preventDefault();
				if (highlightedIndex >= 0 && visibleOptions[highlightedIndex]) {
					setValue(visibleOptions[highlightedIndex].getAttribute('data-value'));
					closeAllComboboxes();
					trigger.focus();
				} else if (visibleOptions.length === 1) {
					setValue(visibleOptions[0].getAttribute('data-value'));
					closeAllComboboxes();
					trigger.focus();
				}
			} else if (e.key === 'Escape') {
				e.preventDefault();
				closeAllComboboxes();
				trigger.focus();
			}
		});

		panel.addEventListener('click', function (e) {
			e.stopPropagation();
		});

		updateTriggerLabel();
	}

	function initRowComboboxes(row) {
		var termSlot = row.querySelector('.ha-pw-term-field');
		var capSlot = row.querySelector('.ha-pw-cap-field');

		if (termSlot && !termSlot.querySelector('.ha-pw-combobox')) {
			createCombobox(
				termSlot,
				termGroups,
				i18n.selectTerm || 'Select a term...',
				i18n.searchTerms || 'Search terms or taxonomy...'
			);
		}

		if (capSlot && !capSlot.querySelector('.ha-pw-combobox')) {
			createCombobox(
				capSlot,
				capabilityGroups,
				i18n.selectCapability || 'Select a capability...',
				i18n.searchCapabilities || 'Search capabilities...'
			);
		}
	}

	function updateRuleCounter() {
		var tableBody = document.getElementById('ha-pw-rules-body');
		var counter = document.getElementById('ha-pw-rule-count');
		if (!tableBody || !counter) {
			return;
		}
		var rows = tableBody.querySelectorAll('tr.ha-pw-rule-row');
		var count = rows.length;
		var tpl = count === 1
			? (i18n.ruleCountSingle || '%d active rule')
			: (i18n.ruleCountPlural || '%d active rules');
		counter.textContent = tpl.replace('%d', String(count));

		var emptyRow = tableBody.querySelector('tr.ha-pw-empty-row');
		if (count === 0 && !emptyRow) {
			var tr = document.createElement('tr');
			tr.className = 'ha-pw-empty-row';
			var td = document.createElement('td');
			td.colSpan = 4;
			td.textContent = i18n.emptyState || 'No rules configured yet. Click "Add New Rule" to restrict a category or term.';
			tr.appendChild(td);
			tableBody.appendChild(tr);
		} else if (count > 0 && emptyRow) {
			emptyRow.remove();
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		var tableBody = document.getElementById('ha-pw-rules-body');
		var addBtn = document.getElementById('ha-pw-add-row');
		var templateRowContainer = document.getElementById('ha-pw-template-row');
		var form = document.getElementById('ha-pw-settings-form');

		if (!tableBody || !addBtn || !templateRowContainer) {
			return;
		}

		var rowCount = parseInt(tableBody.getAttribute('data-row-count') || '0', 10);

		tableBody.querySelectorAll('tr.ha-pw-rule-row').forEach(initRowComboboxes);
		updateRuleCounter();

		addBtn.addEventListener('click', function () {
			var templateTr = templateRowContainer.querySelector('tr');
			if (!templateTr) {
				return;
			}

			var newRow = templateTr.cloneNode(true);
			newRow.innerHTML = newRow.innerHTML.replace(/__INDEX__/g, String(rowCount));

			tableBody.appendChild(newRow);
			initRowComboboxes(newRow);
			rowCount++;
			updateRuleCounter();

			var firstTrigger = newRow.querySelector('.ha-pw-combobox-trigger');
			if (firstTrigger) {
				firstTrigger.focus();
			}
		});

		tableBody.addEventListener('click', function (e) {
			if (e.target && e.target.classList.contains('ha-pw-remove-row')) {
				var row = e.target.closest('tr');
				if (row) {
					row.remove();
					updateRuleCounter();
				}
			}
		});

		document.addEventListener('click', function () {
			if (activeCombobox) {
				closeAllComboboxes();
			}
		});

		if (form) {
			form.addEventListener('submit', function (e) {
				var firstInvalidTrigger = null;
				form.querySelectorAll('.ha-pw-validation-error').forEach(function (el) {
					el.remove();
				});

				tableBody.querySelectorAll('tr.ha-pw-rule-row').forEach(function (row) {
					row.querySelectorAll('.ha-pw-term-field, .ha-pw-cap-field').forEach(function (field) {
						var hidden = field.querySelector('input[type="hidden"]');
						var box = field.querySelector('.ha-pw-combobox');
						if (hidden && !hidden.value) {
							if (box) {
								box.classList.add('has-error');
								if (!firstInvalidTrigger) {
									firstInvalidTrigger = box.querySelector('.ha-pw-combobox-trigger');
								}
							}
							var err = document.createElement('p');
							err.className = 'ha-pw-validation-error';
							err.textContent = i18n.requiredField || 'Please select a value.';
							field.appendChild(err);
						}
					});
				});

				if (firstInvalidTrigger) {
					e.preventDefault();
					firstInvalidTrigger.focus();
				}
			});
		}
	});
})();
