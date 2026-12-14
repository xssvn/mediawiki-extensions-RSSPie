(function () {
	"use strict";

	function showError(box) {
		box.textContent = box.getAttribute("data-rsspie-error");
	}

	function load(box) {
		new mw.Api()
			.get({
				action: "rsspie",
				format: "json",
				url: box.getAttribute("data-rsspie-url"),
				max: box.getAttribute("data-rsspie-max"),
				descriptionlength: box.getAttribute(
					"data-rsspie-descriptionlength",
				),
				dateformat: box.getAttribute("data-rsspie-dateformat"),
				filterin: box.getAttribute("data-rsspie-filterin"),
				filterout: box.getAttribute("data-rsspie-filterout"),
				sort: box.getAttribute("data-rsspie-sort"),
				itemtemplate: box.getAttribute("data-rsspie-itemtemplate"),
				page: box.getAttribute("data-rsspie-page"),
			})
			.done(function (resp) {
				if (resp.rsspie.html !== null) {
					box.insertAdjacentHTML("afterend", resp.rsspie.html);
					box.remove();
				} else {
					showError(box);
				}
			})
			.fail(function () {
				showError(box);
			});
	}

	document.querySelectorAll(".rsspie").forEach(load);
})();
