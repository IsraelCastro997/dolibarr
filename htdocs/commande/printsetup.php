<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require '../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/custom/fractalyxserviceorder/lib/printsettings.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/commande/doc/pdf_fractalyxserviceorder.modules.php';
require_once DOL_DOCUMENT_ROOT.'/custom/fractalyxserviceorder/class/preprintedorder.class.php';

if (!isModEnabled('order') || !empty($user->socid) || !$user->hasRight('commande', 'lire') || !$user->hasRight('commande', 'creer')) {
	accessforbidden();
}

$order = new Commande($db);
if ($order->fetch(GETPOSTINT('id')) <= 0) {
	httponly_accessforbidden('Pedido no encontrado', 404);
}
restrictedArea($user, 'commande', $order->id);

$definitions = fractalyxOrderPrintSettings();
$settings = array();
$errors = array();
foreach ($definitions as $key => $definition) {
	$constant = fractalyxOrderPrintConstant($key);
	$value = getDolGlobalFloat($constant, $definition['default']);
	if (GETPOSTISSET('setting_'.$key)) {
		$raw = str_replace(',', '.', trim(GETPOST('setting_'.$key, 'alphanohtml')));
		if (!is_numeric($raw) || !is_finite((float) $raw) || (float) $raw < $definition['min'] || (float) $raw > $definition['max']) {
			$errors[] = $definition['label'].' debe estar entre '.$definition['min'].' y '.$definition['max'].'.';
		} else {
			$value = (float) $raw;
		}
	}
	$settings[$key] = $value;
}
if ($settings['PAPER_WIDTH'] <= $settings['PAPER_HEIGHT']) {
	$errors[] = 'El ancho del papel debe ser mayor que el alto para imprimir en horizontal.';
}

$preview = GETPOST('preview', 'aZ09');
if (in_array($preview, array('layout', 'pdf'), true)) {
	if ($errors) {
		http_response_code(400);
		header('Content-Type: application/json; charset=UTF-8');
		print json_encode(array('error' => implode(' ', $errors)), JSON_UNESCAPED_UNICODE);
		exit;
	}
	foreach ($settings as $key => $value) {
		$conf->global->{fractalyxOrderPrintConstant($key)} = $value;
	}
	$model = new pdf_fractalyxserviceorder($db);
	if ($preview === 'pdf') {
		$model->renderPdf($order, $langs)->Output(dol_sanitizeFileName($order->ref).'-ajuste.pdf', 'I');
		exit;
	}
	$order->fetch_thirdparty();
	$contact = '';
	$contacts = $order->getIdContact('external', 'CUSTOMER');
	if ($contacts && $order->fetch_contact(reset($contacts)) > 0) {
		$contact = $order->contact;
	}
	$pdf = pdf_getInstance(array($settings['PAPER_HEIGHT'], $settings['PAPER_WIDTH']), 'mm', 'L');
	$pdf->setPrintHeader(false);
	$pdf->setPrintFooter(false);
	$pdf->SetFont(pdf_getPDFFont($langs), '', 8);
	$pdf->AddPage();
	$renderer = new FractalyxPreprintedOrder($pdf, $langs, true);
	$renderer->render($order, $contact);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store');
	print json_encode(array(
		'width' => $settings['PAPER_WIDTH'], 'height' => $settings['PAPER_HEIGHT'],
		'pages' => $pdf->getNumPages(), 'cells' => $renderer->getCells(),
	), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (GETPOST('action', 'aZ09') === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!$errors) {
		$db->begin();
		foreach ($settings as $key => $value) {
			if (dolibarr_set_const($db, fractalyxOrderPrintConstant($key), (string) $value, 'chaine', 0, '', $conf->entity) <= 0) {
				$errors[] = 'No se pudieron guardar los ajustes de impresión.';
				break;
			}
		}
		if ($errors) {
			$db->rollback();
		} else {
			$db->commit();
			setEventMessages('Ajustes de impresión guardados para los pedidos de esta empresa.', null, 'mesgs');
			header('Location: '.DOL_URL_ROOT.'/commande/printsetup.php?id='.$order->id);
			exit;
		}
	}
	setEventMessages(null, $errors, 'errors');
}

llxHeader('', 'Ajustar impresión del pedido', '', '', 0, 0, array('/commande/printsetup.js'), array('/commande/printsetup.css'));
require DOL_DOCUMENT_ROOT.'/commande/tpl/printsetup.tpl.php';
llxFooter();
$db->close();
