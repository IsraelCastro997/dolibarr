<?php
/* Copyright (C) 2026 Fractalyx
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/pdf_cyan.modules.php';

/**
 * Commercial proposal with the Fractalyx print layout.
 */
class pdf_fractalyx extends pdf_cyan
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->name = 'fractalyx';
		$this->description = 'Fractalyx';
		$this->option_multilang = 0;
		$this->format = array(216, 279);
		$this->page_largeur = 216;
		$this->page_hauteur = 279;
	}

	/**
	 * Add the maintenance scope to the printable notes for service quotations.
	 *
	 * @param Propal    $object      Proposal
	 * @param Translate $outputlangs Document language
	 * @param array<string,mixed> $params Additional rendering parameters
	 * @return string Printable HTML
	 */
	public function getExtrafieldsInHtml($object, $outputlangs, $params = array())
	{
		$html = parent::getExtrafieldsInHtml($object, $outputlangs, $params);
		$services = array(
			'Revisión de cada una de sus partes como son: válvula, cilindro, empaques, manómetro y manguera.',
			'Limpieza a cada una de sus partes como son: válvula, cilindro y manguera.',
			'Presurización a base de nitrógeno (presión contenida).',
			'Cambio de etiqueta, así como sello de garantía (collarín y cincho de seguridad).',
			'Baño de pintura al equipo que lo requiera.',
			'Colocación de holograma bajo la norma NOM-154-SCFI-2005.',
		);

		$maintenanceHtml = '<b>NUESTRO SERVICIO DE MANTENIMIENTO INCLUYE:</b><br>';
		foreach ($services as $index => $service) {
			$maintenanceHtml .= ($index + 1).'. '.dol_htmlentities($service).'<br>';
		}

		return dol_concatdesc($html, $maintenanceHtml);
	}

	/** {@inheritDoc} */
	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		global $conf, $langs, $hookmanager, $action;

		$outputlangs = $outputlangs ?: $langs;
		$outputlangs->loadLangs(array('main', 'propal', 'products', 'companies', 'bills', 'sendings'));
		$entity = $object->entity ?? $conf->entity;
		$dir = $conf->propal->multidir_output[$entity] ?? '';
		$ref = $object->specimen ? 'SPECIMEN' : dol_sanitizeFileName($object->ref);
		if (!$dir || !$ref) {
			$this->error = $outputlangs->trans('ErrorConstantNotDefined', 'PROPAL_OUTPUTDIR');
			return 0;
		}
		if (!$object->specimen) {
			$dir .= '/'.$ref;
		}
		if (!is_dir($dir) && dol_mkdir($dir) < 0) {
			$this->error = $outputlangs->trans('ErrorCanNotCreateDir', $dir);
			return 0;
		}
		$file = $dir.'/'.$ref.'.pdf';
		$object->fetch_thirdparty();
		$hookmanager->initHooks(array('pdfgeneration'));
		$parameters = array('file' => $file, 'object' => $object, 'outputlangs' => $outputlangs);
		if ($hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action) < 0) {
			$this->error = $hookmanager->error;
			return -1;
		}

		$pdf = $this->renderPdf($object, $outputlangs, $hidedetails, $hidedesc, $hideref);
		$pdf->Output($file, 'F');
		dolChmod($file);
		$this->result = array('fullpath' => $file);
		if ($hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action) < 0) {
			$this->error = $hookmanager->error;
			return -1;
		}
		return 1;
	}

	/**
	 * Build the current quotation PDF in memory.
	 *
	 * @param Propal $object Proposal
	 * @param Translate $outputlangs Output language
	 * @param int $hidedetails Hide line details
	 * @param int $hidedesc Hide descriptions
	 * @param int $hideref Hide references
	 * @return TCPDF
	 */
	public function renderPdf($object, $outputlangs, $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		$outputlangs->loadLangs(array('main', 'propal', 'products', 'companies', 'bills', 'sendings'));
		$object->fetch_thirdparty();
		$pdf = pdf_getInstance($this->format);
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetMargins(12, 10, 12);
		$pdf->SetAutoPageBreak(true, 12);
		$pdf->SetTitle('Cotización '.$object->ref);
		$pdf->SetCreator('Fractalyx');
		$pdf->SetFont(pdf_getPDFFont($outputlangs), '', 10);
		$pdf->AddPage();
		$this->printProposalHeader($pdf, $object, $outputlangs);

		$pdf->SetFont('', '', 9.5);
		$pdf->SetDrawColor(159, 42, 38);
		$pdf->SetLineWidth(0.3);
		$html = '<table cellpadding="4" border="1"><thead><tr bgcolor="#d79898" align="center" style="font-weight:bold;">'
			.'<th width="60%">DESCRIPCIÓN</th><th width="13%">CANTIDAD</th><th width="14%">PRECIO<br>UNITARIO</th><th width="13%">IMPORTE</th></tr></thead>';
		foreach ($object->lines as $i => $line) {
			$description = pdf_getlinedesc($object, $i, $outputlangs, $hideref, $hidedesc);
			if (!$hidedetails && !empty($line->remise_percent)) {
				$description .= '<br>Descuento: '.price($line->remise_percent, 0, $outputlangs).'%';
			}
			$html .= '<tr nobr="true"><td style="border: 1px solid #ab2424;" width="60%">'.dol_htmlentitiesbr($description, 1).'</td>'
				.'<td style="border: 1px solid #ab2424;" width="13%" align="center">'.pdf_getlineqty($object, $i, $outputlangs, $hidedetails).'</td>';
			foreach (array(14 => pdf_getlineupexcltax($object, $i, $outputlangs, $hidedetails), 13 => pdf_getlinetotalexcltax($object, $i, $outputlangs, $hidedetails)) as $width => $amount) {
				$html .= '<td style="border: 1px solid #ab2424;" width="'.$width.'%" align="right">'.(preg_match('/^-?[0-9]/', $amount) ? '$' : '').$amount.'</td>';
			}
			$html .= '</tr>';
		}
		$pdf->writeHTML($html.'</table>', false, false, true, false, '');
		$this->printProposalSummary($pdf, $object, $outputlangs);
		if ($object->status == Propal::STATUS_DRAFT && getDolGlobalString('PROPALE_DRAFT_WATERMARK')) {
			for ($page = 1; $page <= $pdf->getNumPages(); $page++) {
				$pdf->setPage($page);
				pdf_watermark($pdf, $outputlangs, $this->page_hauteur, $this->page_largeur, 'mm', getDolGlobalString('PROPALE_DRAFT_WATERMARK'));
			}
		}
		return $pdf;
	}

	/**
	 * @param TCPDF $pdf Document
	 * @param Propal $object Proposal
	 * @param Translate $outputlangs Output language
	 * @return void
	 */
	private function printProposalHeader($pdf, $object, $outputlangs)
	{
		global $conf;

		$company = $this->emetteur;
		$width = $pdf->getPageWidth() - 24;
		$logoDir = $conf->mycompany->multidir_output[$object->entity ?? $conf->entity] ?? $conf->mycompany->dir_output;
		if (!empty($company->logo) && is_readable($logoDir.'/logos/'.$company->logo)) {
			$pdf->Image($logoDir.'/logos/'.$company->logo, 12, 9, 40, 31, '', '', '', false, 300, '', false, false, 0, 'LM');
		} else {
			$pdf->SetTextColor(151, 39, 35);
			$pdf->SetFont('', 'B', 17);
			$pdf->MultiCell(54, 6, $company->name, 0, 'L', false, 1, 12, 17);
		}
		$pdf->SetFont('', '', 10);
		$pdf->SetTextColor(20, 20, 20);
		$whatsapp = ($company->socialnetworks['whatsapp'] ?? '') ?: ($company->phone_mobile ?? '');
		$channels = array_filter(array(
			$company->phone ? 'Tel. '.$company->phone : '',
			$whatsapp ? 'WhatsApp '.$whatsapp : '',
			$company->email,
		));
		$pdf->MultiCell($width - 35, 5, implode('    ', $channels), 0, 'C', false, 1, 47, 30);
		$pdf->SetY(max(42, $pdf->GetY() + 2));
		$customer = $object->thirdparty;
		$contacts = $object->getIdContact('external', 'CUSTOMER');
		$contact = $contacts && $object->fetch_contact($contacts[0]) > 0 ? $object->contact : null;
		$sales = $object->getIdContact('internal', 'SALESREPFOLL');
		$agent = $sales && $object->fetch_user($sales[0]) > 0 ? $object->user->getFullName($outputlangs) : '';
		$date = ($company->town ? $company->town.' a ' : '').dol_print_date($object->date, 'daytext', false, $outputlangs);
		$customerName = $customer->name ?? '';
		$person = $contact ? $contact->getFullName($outputlangs) : '';
		$phone = $contact->phone_pro ?? '';
		$phone = $phone ?: ($contact->phone_mobile ?? '') ?: ($customer->phone ?? '');
		$email = ($contact->email ?? '') ?: ($customer->email ?? '');
		$details = array_filter(array($person !== $customerName ? $person : '', $phone ? 'Tel. '.$phone : '', $email));
		$title = ($object->status == Propal::STATUS_DRAFT ? 'BORRADOR ' : 'PRES. ').$object->ref;
		$html = '<table cellpadding="2"><tr><td width="46%"><b style="color:#a02725;">'.dol_htmlentities($title).'</b></td>'
			.'<td width="54%" align="right"><b>'.dol_htmlentities($date).'</b></td></tr>'
			.'<tr><td><b>At’n: '.dol_htmlentities($customerName).'</b></td><td align="right" style="color:#9d5555;">'
			.($agent ? 'AGENTE DE VENTAS: '.dol_htmlentities($agent) : '').'</td></tr></table>';
		if ($details) {
			$html .= dol_htmlentities(implode('     ', $details)).'<br>';
		}
		$html .= '<b>Por medio de la presente pongo a su consideración la siguiente cotización.</b>';
		$pdf->writeHTML($html, true, false, true, false, '');
		$pdf->Ln(1);
	}

	/**
	 * @param TCPDF $pdf Document
	 * @param Propal $object Proposal
	 * @param Translate $outputlangs Output language
	 * @return void
	 */
	private function printProposalSummary($pdf, $object, $outputlangs)
	{
		global $conf;

		$foreign = isModEnabled('multicurrency') && $object->multicurrency_tx != 1;
		$currency = $foreign ? $object->multicurrency_code : $conf->currency;
		$prefix = $foreign ? 'multicurrency_total_' : 'total_';
		$totals = array('SUBTOTAL' => $object->{$prefix.'ht'}, 'IVA' => $object->{$prefix.'tva'});
		$retentionMode = $object->getRetentionMode();
		if ($retentionMode !== '') {
			$retentions = Propal::calculateRetentions((float) $object->{$prefix.'ht'}, $retentionMode, $foreign ? $currency : '');
			$totals['ISR RET. 1.25 %'] = $foreign ? -$retentions['isr'] : $object->total_localtax1;
			$totals['IVA RET. 10.6667 %'] = $foreign ? -$retentions['iva'] : $object->total_localtax2;
		} else {
			foreach (array(1, 2) as $index) {
				$tax = $object->{$prefix.'localtax'.$index} ?? 0;
				if ((float) $tax != 0) {
					$totals['IMP. LOCAL '.$index] = $tax;
				}
			}
		}
		$totals['TOTAL '.$currency] = $object->{$prefix.'ttc'};
		$note = trim(dol_string_nohtmltag((string) $object->note_public, 0));
		$retentionNotices = array(
			'none' => 'NOTA: ESTA COTIZACIÓN NO INCLUYE RETENCIONES. EL TOTAL CONSIDERA EL SUBTOTAL Y EL IVA TRASLADADO INDICADO.',
			'isr' => 'NOTA: SE DESCUENTA ISR RETENIDO DEL 1.25 % SOBRE EL SUBTOTAL. TOTAL = SUBTOTAL + IVA TRASLADADO - ISR RETENIDO.',
			'isr_iva' => 'NOTA: SE DESCUENTA ISR DEL 1.25 % E IVA RETENIDO DEL 10.6667 % SOBRE EL SUBTOTAL. TOTAL = SUBTOTAL + IVA TRASLADADO - ISR RETENIDO - IVA RETENIDO.',
		);
		$retentionNotice = $retentionNotices[$retentionMode] ?? 'NOTA: EL TOTAL CONSIDERA LOS IMPUESTOS Y LAS RETENCIONES GUARDADOS EN ESTA COTIZACIÓN.';
		$pdf->Ln(1);
		$pdf->SetFont('', '', 9);
		$html = '<table cellpadding="2"><tr nobr="true"><td width="65%" bgcolor="#fff500">'
			.'<b>'.dol_htmlentities($retentionNotice).'</b></td>'
			.'<td width="35%"><table border="1" cellpadding="2">';
		foreach ($totals as $label => $value) {
			$html .= '<tr'.($value < 0 ? ' bgcolor="#fff500"' : '').'><td style="border: 1px solid #ab2424;" align="center"><b>'.$label.'</b></td>'
				.'<td style="border: 1px solid #ab2424;" align="right"><b>$'.price($value, 0, $outputlangs).'</b></td></tr>';
		}
		$pdf->writeHTML($html.'</table></td></tr></table>', false, false, true, false, '');
		if ($note !== '') {
			$pdf->writeHTML('<b>NOTA:</b> '.dol_htmlentitiesbr($note), true, false, true, false, '');
		}

		$terms = array();
		if ($object->availability) {
			$terms[] = 'Nuestra entrega es '.$object->availability.'.';
		}
		if ($object->delivery_date) {
			$terms[] = 'Fecha de entrega: '.dol_print_date($object->delivery_date, 'day', false, $outputlangs);
		}
		if ($object->shipping_method_id && !getDolGlobalString('PROPOSAL_PDF_HIDE_DELIVERYMODE')) {
			$terms[] = dol_getIdFromCode($this->db, (string) $object->shipping_method_id, 'c_shipment_mode', 'rowid', 'libelle');
		}
		$terms[] = 'Recolección y entrega en sus instalaciones.';
		$terms[] = 'Otorgamos carta responsiva (garantía) dirigida a Protección Civil.';
		$extraTerm = getDolGlobalString('FRACTALYX_MAINTENANCE_EXTRA_TERM');
		if ($extraTerm !== '') {
			$terms[] = $extraTerm;
		}
		if ($object->cond_reglement_code && !getDolGlobalString('PROPOSAL_PDF_HIDE_PAYMENTTERM')) {
			$key = 'PaymentCondition'.$object->cond_reglement_code;
			$term = $outputlangs->transnoentities($key);
			if ($term === $key) {
				$term = $object->cond_reglement_doc ?: $object->cond_reglement_label;
			}
			$terms[] = str_replace('__DEPOSIT_PERCENT__', (string) $object->deposit_percent, $term);
		}
		if ($object->fin_validite) {
			$terms[] = 'Vigencia hasta el '.dol_print_date($object->fin_validite, 'day', false, $outputlangs).'.';
		}
		$pdf->Ln(1);
		$pdf->SetFont('', '', 10.5);
		$pdf->setCellHeightRatio(1.38);
		$html = $this->getExtrafieldsInHtml($object, $outputlangs);
		if ($terms) {
			$html .= '<b>TÉRMINOS Y CONDICIONES:</b><br>';
			foreach ($terms as $index => $term) {
				$html .= ($index + 1).'. '.dol_htmlentities($term).'<br>';
			}
		}
		$html .= '<b>NUESTRAS FORMAS DE PAGO:</b><br>';
		if ($object->mode_reglement_code) {
			$key = 'PaymentType'.$object->mode_reglement_code;
			$method = $outputlangs->transnoentities($key);
			$html .= 'Forma seleccionada: '.dol_htmlentities($method === $key ? $object->mode_reglement : $method).'<br>';
		}
		$html .= '1. Efectivo<br>2. Transferencia electrónica<br>3. Depósito bancario o tarjeta<br>';
		if (getDolGlobalString('PROPOSAL_FREE_TEXT')) {
			$html .= '<br>'.dol_htmlentitiesbr(getDolGlobalString('PROPOSAL_FREE_TEXT'));
		}
		$pdf->writeHTML($html, true, false, true, false, '');
	}
}
