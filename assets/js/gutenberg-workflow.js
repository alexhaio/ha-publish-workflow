(function () {
	'use strict';

	if (!window.wp || !wp.data || !wp.data.subscribe || !window.haPwWorkflowData) {
		return;
	}

	var restrictedData = window.haPwWorkflowData.restrictedTerms || {};
	var restrictedTermIds = Object.keys(restrictedData).map(Number);

	if (restrictedTermIds.length === 0) {
		return;
	}

	var noticePrefix = window.haPwWorkflowData.noticePrefix || 'Notice: Due to the selected category/term(s), this post will be submitted for review upon saving:';
	var itemFormat = window.haPwWorkflowData.itemFormat || '"%1$s" (requires capability "%2$s")';

	var lastTermString = null;
	var preRestrictionStatus = null;
	var noticeId = 'ha-pw-review-notice';

	function formatItem(termName, capability) {
		return itemFormat.replace('%1$s', termName).replace('%2$s', capability);
	}

	wp.data.subscribe(function () {
		var editor = wp.data.select('core/editor');
		var coreSelect = wp.data.select('core');
		var notices = wp.data.select('core/notices');

		if (!editor || !coreSelect || !notices) {
			return;
		}

		var taxonomies = coreSelect.getTaxonomies ? coreSelect.getTaxonomies() : [];
		if (!taxonomies || taxonomies.length === 0) {
			return;
		}

		var currentPost = editor.getCurrentPost();
		if (currentPost && currentPost.status === 'publish') {
			return;
		}

		var currentTerms = [];
		taxonomies.forEach(function (tax) {
			var restBase = tax.rest_base || tax.slug;
			var terms = editor.getEditedPostAttribute(restBase);
			if (Array.isArray(terms)) {
				currentTerms = currentTerms.concat(terms);
			}
		});

		var currentTermString = currentTerms
			.map(Number)
			.sort(function (a, b) {
				return a - b;
			})
			.join(',');

		if (lastTermString === currentTermString) {
			return;
		}
		lastTermString = currentTermString;

		var matchedTerms = currentTerms
			.map(Number)
			.filter(function (termId) {
				return restrictedTermIds.indexOf(termId) !== -1;
			});

		var currentStatus = editor.getEditedPostAttribute('status');

		if (matchedTerms.length > 0) {
			var uniqueMessages = [];
			matchedTerms.forEach(function (termId) {
				var data = restrictedData[termId];
				if (!data) {
					return;
				}
				var text = formatItem(data.termName, data.capability);
				if (uniqueMessages.indexOf(text) === -1) {
					uniqueMessages.push(text);
				}
			});

			var msg = noticePrefix + ' ' + uniqueMessages.join(', ') + '.';

			wp.data.dispatch('core/notices').removeNotice(noticeId);
			wp.data.dispatch('core/notices').createNotice(
				'warning',
				msg,
				{ id: noticeId, isDismissible: false }
			);

			if (currentStatus !== 'pending') {
				preRestrictionStatus = currentStatus;
				wp.data.dispatch('core/editor').editPost({ status: 'pending' });
			}
		} else {
			wp.data.dispatch('core/notices').removeNotice(noticeId);

			if (currentStatus === 'pending') {
				var revertTo = preRestrictionStatus ? preRestrictionStatus : 'draft';
				if (revertTo === 'pending') {
					revertTo = 'draft';
				}
				wp.data.dispatch('core/editor').editPost({ status: revertTo });
			}
		}
	});
})();
