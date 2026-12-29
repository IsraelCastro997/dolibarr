/* SPDX-License-Identifier: GPL-3.0-or-later */
(() => {
	"use strict";

	function init() {
		const form = document.getElementById("fx-print-settings");
		if (!form) return;
		const sheet = document.getElementById("fx-print-sheet");
		const values = document.getElementById("fx-print-values");
		const scan = document.getElementById("fx-print-scan");
		const reference = document.getElementById("fx-print-stationery");
		const status = document.getElementById("fx-print-status");
		const page = document.getElementById("fx-print-page");
		const testLink = document.getElementById("fx-print-test");
		const inputs = Array.from(form.querySelectorAll('input[name^="setting_"]'));
		let layout;
		let pending;
		let timer;
		let dirty = false;

		function previewUrl(kind) {
			const url = new URL(sheet.dataset.endpoint, window.location.href);
			url.searchParams.set("id", sheet.dataset.order);
			url.searchParams.set("preview", kind);
			inputs.forEach(input => url.searchParams.set(input.name, input.value));
			return url;
		}

		function draw() {
			if (!layout) return;
			sheet.setAttribute("viewBox", `0 0 ${layout.width} ${layout.height}`);
			const sx = layout.width / 279.4;
			const sy = layout.height / 215.9;
			reference.setAttribute("transform", `translate(${149.596 * sx} ${107.222 * sy}) rotate(-90)`);
			scan.setAttribute("x", -214.815 * sy / 2);
			scan.setAttribute("y", -296.948 * sx / 2);
			scan.setAttribute("width", 214.815 * sy);
			scan.setAttribute("height", 296.948 * sx);
			values.replaceChildren();
			layout.cells.filter(cell => cell.page === Number(page.value)).forEach(cell => {
				const text = document.createElementNS("http://www.w3.org/2000/svg", "text");
				const x = cell.align === "C" ? cell.x + cell.width / 2
					: cell.align === "R" ? cell.x + cell.width - 0.5 : cell.x + 0.5;
				text.setAttribute("x", x);
				text.setAttribute("y", cell.y + cell.height / 2);
				text.setAttribute("font-size", cell.fontSize * 25.4 / 72);
				text.setAttribute("font-family", "Arial, Helvetica, sans-serif");
				text.setAttribute("text-anchor", cell.align === "C" ? "middle" : cell.align === "R" ? "end" : "start");
				text.setAttribute("dominant-baseline", "central");
				text.textContent = cell.text;
				values.appendChild(text);
			});
		}

		async function refresh() {
			if (pending) pending.abort();
			if (!form.checkValidity()) {
				status.textContent = "Revisa los valores indicados antes de probar la impresión.";
				testLink.removeAttribute("href");
				return;
			}
			pending = new AbortController();
			status.textContent = "Actualizando vista previa…";
			try {
				const response = await fetch(previewUrl("layout"), {signal: pending.signal, credentials: "same-origin"});
				if (!response.ok) throw new Error("No se pudo actualizar la vista previa. Revisa los valores o tu sesión.");
				layout = await response.json();
				if (!Array.isArray(layout.cells)) throw new Error("La sesión no devolvió la vista previa del pedido.");
				const selectedPage = Math.min(Number(page.value) || 1, layout.pages);
				page.replaceChildren();
				for (let number = 1; number <= layout.pages; number++) {
					const option = document.createElement("option");
					option.value = String(number);
					option.textContent = String(number);
					page.appendChild(option);
				}
				page.value = String(selectedPage);
				document.getElementById("fx-print-page-label").hidden = layout.pages <= 1;
				draw();
				testLink.href = previewUrl("pdf").toString();
				status.textContent = dirty ? "Vista previa actualizada. Cambios pendientes de guardar." : "Vista previa con los ajustes guardados.";
			} catch (error) {
				if (error.name !== "AbortError") status.textContent = error.message;
			}
		}

		function changed() {
			dirty = true;
			clearTimeout(timer);
			timer = setTimeout(refresh, 180);
		}

		inputs.forEach(input => input.addEventListener("input", changed));
		form.querySelectorAll("button[data-axis]").forEach(button => button.addEventListener("click", () => {
			const input = document.getElementById("setting_" + button.dataset.axis);
			const proposed = Number(input.value) + Number(button.dataset.delta);
			input.value = Math.max(Number(input.min), Math.min(Number(input.max), proposed)).toFixed(1);
			changed();
		}));
		document.getElementById("fx-print-reset").addEventListener("click", () => {
			inputs.forEach(input => { input.value = input.dataset.default; });
			changed();
		});
		document.getElementById("fx-print-reference").addEventListener("change", event => {
			reference.style.display = event.target.checked ? "" : "none";
		});
		page.addEventListener("change", draw);
		refresh();
	}

	if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
	else init();
})();
