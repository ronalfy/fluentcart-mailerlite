(function () {
	var config = window.mediaronFcmlIntegrations || {};
	var title = config.title || 'MailerLite';
	var hash = config.hash || '#/integrations/mailerlite';
	var label = config.label || 'Settings';
	var running = false;

	function cardTitle(card) {
		var heading = card.querySelector('h3.title');
		if (!heading) {
			return '';
		}
		var nodes = heading.childNodes;
		var index;
		for (index = 0; index < nodes.length; index++) {
			if (nodes[index].nodeType !== 3) {
				continue;
			}
			var text = String(nodes[index].textContent || '').replace(/\s+/g, ' ').trim();
			if (text) {
				return text;
			}
		}
		return '';
	}

	function openSettings() {
		if (window.location.hash !== hash) {
			window.location.hash = hash;
		}
	}

	function enhance(root) {
		var cards = root.querySelectorAll('.fct-integration-card');
		Array.prototype.forEach.call(cards, function (card) {
			if (cardTitle(card) !== title) {
				return;
			}

			card.classList.add('mediaron-fcml-card');

			if (!card.getAttribute('data-fcml-bound')) {
				card.setAttribute('data-fcml-bound', '1');
				card.addEventListener('click', function (event) {
					if (event.target.closest('a, button')) {
						return;
					}
					openSettings();
				});
			}

			if (card.querySelector('.mediaron-fcml-settings-link')) {
				return;
			}

			var description = card.querySelector('p.desc');
			if (!description || !description.parentNode) {
				return;
			}

			var link = document.createElement('a');
			link.className = 'mediaron-fcml-settings-link';
			link.href = hash;
			link.textContent = label;
			description.parentNode.appendChild(link);
		});
	}

	function scan() {
		if (running) {
			return;
		}
		var app = document.getElementById('fluent_cart_plugin_app');
		if (!app) {
			return;
		}
		running = true;
		enhance(app);
		running = false;
	}

	function start() {
		var app = document.getElementById('fluent_cart_plugin_app');
		if (!app) {
			return;
		}
		scan();
		var observer = new MutationObserver(scan);
		observer.observe(app, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
