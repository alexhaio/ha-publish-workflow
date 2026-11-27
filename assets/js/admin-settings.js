(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var tableBody = document.getElementById('ha-pw-rules-body');
		var addBtn = document.getElementById('ha-pw-add-row');
		var templateRowContainer = document.getElementById('ha-pw-template-row');

		if (!tableBody || !addBtn || !templateRowContainer) {
			return;
		}

		var rowCount = parseInt(tableBody.getAttribute('data-row-count') || '1', 10);
		var filterPlaceholder = (window.haPwSettingsData && window.haPwSettingsData.filterPlaceholder)
			? window.haPwSettingsData.filterPlaceholder
			: 'Filter terms...';

		function initTermFilter(selectElement) {
			if (!selectElement || selectElement.hasAttribute('data-filtered')) {
				return;
			}
			selectElement.setAttribute('data-filtered', 'true');

			var input = document.createElement('input');
			input.type = 'text';
			input.placeholder = filterPlaceholder;
			input.className = 'ha-pw-term-filter';
			input.style.width = '100%';
			input.style.marginBottom = '5px';
			input.style.boxSizing = 'border-box';

			selectElement.parentNode.insertBefore(input, selectElement);
			var originalHTML = selectElement.innerHTML;

			input.addEventListener('input', function () {
				var selectedValue = selectElement.value;
				var filterValue = this.value.toLowerCase();
				selectElement.innerHTML = originalHTML;

				if (filterValue) {
					var optgroups = selectElement.querySelectorAll('optgroup');
					optgroups.forEach(function (group) {
						var options = group.querySelectorAll('option');
						var hasMatch = false;

						options.forEach(function (opt) {
							if (opt.textContent.toLowerCase().indexOf(filterValue) > -1 || opt.value === selectedValue) {
								hasMatch = true;
							} else {
								opt.remove();
							}
						});

						if (!hasMatch) {
							group.remove();
						}
					});
				}

				if (selectedValue) {
					selectElement.value = selectedValue;
				}
			});
		}

		tableBody.querySelectorAll('.ha-pw-term-select').forEach(initTermFilter);

		addBtn.addEventListener('click', function () {
			var templateTr = templateRowContainer.querySelector('tr');
			if (!templateTr) {
				return;
			}

			var newRow = templateTr.cloneNode(true);
			newRow.innerHTML = newRow.innerHTML.replace(/__INDEX__/g, String(rowCount));

			tableBody.appendChild(newRow);
			initTermFilter(newRow.querySelector('.ha-pw-term-select'));
			rowCount++;
		});

		tableBody.addEventListener('click', function (e) {
			if (e.target && e.target.classList.contains('ha-pw-remove-row')) {
				var row = e.target.closest('tr');
				if (row) {
					row.remove();
				}
			}
		});
	});
})();
