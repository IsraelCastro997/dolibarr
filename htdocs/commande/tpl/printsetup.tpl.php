<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * @var Commande $order
 * @var array<string,array{label:string,default:float,min:float,max:float,step:float}> $definitions
 * @var array<string,float> $settings
 */
if (!defined('DOL_DOCUMENT_ROOT') || empty($order)) {
	exit;
}
print '<div class="fx-print-editor">';
print '<div class="fx-print-heading"><div><h1>Ajustar impresión del pedido</h1><p>Pedido '.dol_escape_htmltag($order->ref).' · Papel membretado</p></div>';
print '<a class="button" href="'.DOL_URL_ROOT.'/commande/card.php?id='.$order->id.'">Volver al pedido</a></div>';
print '<div class="fx-print-columns"><form id="fx-print-settings" method="post" action="'.DOL_URL_ROOT.'/commande/printsetup.php?id='.$order->id.'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
print '<input type="hidden" name="id" value="'.$order->id.'">';
print '<h2>Posición del texto</h2><p>Las flechas mueven todos los datos 0.5 mm.</p>';
print '<div class="fx-print-arrows"><button type="button" data-axis="OFFSET_Y" data-delta="-0.5" aria-label="Mover arriba">↑</button>';
print '<div><button type="button" data-axis="OFFSET_X" data-delta="-0.5" aria-label="Mover izquierda">←</button>';
print '<button type="button" data-axis="OFFSET_Y" data-delta="0.5" aria-label="Mover abajo">↓</button>';
print '<button type="button" data-axis="OFFSET_X" data-delta="0.5" aria-label="Mover derecha">→</button></div></div>';
foreach ($definitions as $key => $definition) {
	if ($key === 'SCALE_X') {
		print '<details class="fx-print-advanced"><summary>Papel y escala</summary>';
	}
	print '<label for="setting_'.$key.'">'.dol_escape_htmltag($definition['label']).'</label>';
	print '<input type="number" id="setting_'.$key.'" name="setting_'.$key.'" value="'.$settings[$key].'" min="'.$definition['min'].'" max="'.$definition['max'].'" step="'.$definition['step'].'" data-default="'.$definition['default'].'" required>';
	if ($key === 'FONT_SIZE') {
		print '<p>El texto se adapta al espacio disponible en cada casilla.</p>';
	}
}
print '</details><p class="fx-print-help">Los cambios se prueban en la vista previa. Al guardar se aplican a todos los pedidos de esta empresa.</p>';
print '<button class="button fx-print-save" type="submit">Guardar ajustes</button>';
print '<button class="button fx-print-reset" type="button" id="fx-print-reset">Restablecer valores iniciales</button>';
print '</form><section class="fx-print-preview" aria-label="Vista previa de alineación">';
print '<div class="fx-print-preview-actions"><label><input type="checkbox" id="fx-print-reference" checked> Mostrar hoja de referencia</label>';
print '<label id="fx-print-page-label" hidden>Página <select id="fx-print-page"></select></label>';
print '<a class="button" id="fx-print-test" target="_blank" rel="noopener" href="#">Probar PDF</a></div>';
print '<p id="fx-print-status" role="status" aria-live="polite">Cargando vista previa…</p>';
print '<div class="fx-print-paper"><svg id="fx-print-sheet" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Datos sobre la hoja membretada" data-endpoint="'.DOL_URL_ROOT.'/commande/printsetup.php" data-order="'.$order->id.'">';
print '<g id="fx-print-stationery"><image id="fx-print-scan" href="'.DOL_URL_ROOT.'/custom/fractalyxserviceorder/img/orden-servicio-referencia.jpg" preserveAspectRatio="none"></image></g>';
print '<g id="fx-print-values"></g></svg></div>';
print '<p class="fx-print-help">El escaneo es una guía visual. El PDF imprime los datos y deja libre el número del papel. Imprime a tamaño real (100 %).</p>';
print '</section></div></div>';
