<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once DOL_DOCUMENT_ROOT.'/core/modules/fichinter/doc/pdf_soleil.modules.php';

/**
 * Printable service order based on the intervention and its workshop fields.
 */
class pdf_fractalyxserviceorder extends pdf_soleil
{
	/** @param DoliDB $db Database handler */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->name = 'fractalyxserviceorder';
		$this->description = 'Orden de servicio Fractalyx';
		$this->format = array(216, 279);
	}

	/** @var string Printed document title */
	protected $documentTitle = 'Orden de servicio';

	/** @var string Suffix that keeps this PDF separate from other models */
	protected $fileSuffix = '';

	/** @var string PDF page orientation */
	protected $orientation = 'L';

	/**
	 * Create the PDF in the standard intervention document folder.
	 *
	 * @param Fichinter|Commande $object Intervention or customer order
	 * @param ?Translate $outputlangs     Document language
	 * @param string     $srctemplatepath Source template path
	 * @param int        $hidedetails     Hide details
	 * @param int        $hidedesc        Hide descriptions
	 * @param int        $hideref         Hide references
	 * @return int Generation result
	 */
	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		global $action, $conf, $hookmanager, $langs;

		$outputlangs = $outputlangs ?: $langs;
		$outputlangs->loadLangs(array('main', 'companies', 'interventions'));
		$output = $object->element === 'commande' ? $conf->commande : $conf->ficheinter;
		$baseDir = $output->multidir_output[$object->entity] ?? $output->dir_output;
		if (empty($baseDir)) {
			$this->error = $langs->trans('ErrorConstantNotDefined', $object->element === 'commande' ? 'COMMANDE_OUTPUTDIR' : 'FICHEINTER_OUTPUTDIR');
			return 0;
		}
		$ref = $object->specimen ? 'SPECIMEN' : dol_sanitizeFileName($object->ref);
		$directory = $object->specimen ? $baseDir : $baseDir.'/'.$ref;
		if (!is_dir($directory) && dol_mkdir($directory) < 0) {
			$this->error = $langs->trans('ErrorCanNotCreateDir', $directory);
			return 0;
		}
		$file = $directory.'/'.$ref.($object->specimen ? '' : $this->fileSuffix).'.pdf';

		if (!is_object($hookmanager)) {
			require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($this->db);
		}
		$hookmanager->initHooks(array('pdfgeneration'));
		$parameters = array('file' => $file, 'object' => $object, 'outputlangs' => $outputlangs);
		if ($hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action) < 0) {
			$this->error = $hookmanager->error;
			$this->errors = $hookmanager->errors;
			return -1;
		}

		$pdf = $this->renderPdf($object, $outputlangs);
		$pdf->Output($file, 'F');
		dolChmod($file);
		if ($hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action) < 0) {
			$this->error = $hookmanager->error;
			$this->errors = $hookmanager->errors;
			return -1;
		}
		$this->result = array('fullpath' => $file);

		return 1;
	}

	/**
	 * Render an intervention document without saving an attachment.
	 *
	 * @param Fichinter|Commande $object Intervention or customer order
	 * @param Translate $outputlangs Document language
	 * @return TCPDF
	 */
	public function renderPdf($object, $outputlangs)
	{
		global $conf;

		$outputlangs->loadLangs(array('main', 'companies', 'interventions'));
		$object->fetch_thirdparty();
		$contact = '';
		$contactIds = $object->getIdContact('external', 'CUSTOMER');
		if ($contactIds && $object->fetch_contact(reset($contactIds)) > 0) {
			$contact = $object->contact;
		}

		$pdf = pdf_getInstance($this->format, 'mm', $this->orientation);
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetMargins(10, 10, 10);
		$pdf->SetAutoPageBreak(true, 12);
		$pdf->SetTitle($this->documentTitle.' '.$object->ref);
		$pdf->SetFont(pdf_getPDFFont($outputlangs), '', 9);
		$pdf->AddPage();

		$logoDir = $conf->mycompany->multidir_output[$object->entity] ?? $conf->mycompany->dir_output;
		if ($object->element === 'commande') {
			$this->renderCustomerOrder($pdf, $object, $outputlangs, $contact, $logoDir);
		} else {
			$this->renderDocument($pdf, $object, $outputlangs, $contact, $logoDir);
		}
		return $pdf;
	}

	/**
	 * @param TCPDF $pdf PDF instance
	 * @param Commande $order Customer order
	 * @param Translate $outputlangs Document language
	 * @param Contact|string $contact Customer contact
	 * @param string $logoDir Company document directory
	 * @return void
	 */
	protected function renderCustomerOrder($pdf, $order, $outputlangs, $contact, $logoDir)
	{
		$pdf->SetFont('', '', 8.5);
		$encode = static function ($value) {
			return dol_htmlentitiesbr(trim(dol_string_nohtmltag((string) $value, 0)));
		};
		$date = static function ($value) use ($outputlangs) {
			return $value ? dol_print_date($value, 'day', 'tzserver', $outputlangs) : '________________';
		};
		$company = $this->emetteur;
		$customer = $order->thirdparty;
		$fields = $order->array_options ?? array();
		$style = 'border-color:#a83d42;color:#272020;';
		$headingStyle = 'background-color:#f4dddd;color:#77282d;';
		$agents = array('PQS' => 'PQS', 'CO2' => 'CO2', 'AGUA' => 'Agua', 'LIMPIO' => 'A. limpio', 'AFFF' => 'AFFF', 'K' => 'Clase K');
		$lines = array();
		foreach ($order->lines as $line) {
			if ((int) $line->product_type === 9) {
				continue;
			}
			$details = $line->array_options ?? array();
			$description = $line->product_label ?: $line->label;
			$notes = trim(dol_string_nohtmltag((string) $line->desc, 0));
			if ($notes !== '' && $notes !== $description) {
				$description .= ($description !== '' ? "\n" : '').$notes;
			}
			if ((float) $line->subprice > 0) {
				$description .= "\nP. unitario: $".price($line->subprice, 0, $outputlangs);
			}
			$lines[] = array(
				$details['options_fx_qty'] ?? $line->qty,
				($details['options_fx_model'] ?? '') ?: $line->product_ref,
				$details['options_fx_agent'] ?? '',
				$description,
			);
		}
		$rowsPerPage = 8;
		$pages = array_chunk($lines ?: array(array('', '', '', '')), $rowsPerPage);
		foreach ($pages as $index => $rows) {
			if ($index > 0) {
				$pdf->AddPage();
			}
			$pdf->SetDrawColor(168, 61, 66);
			$pdf->RoundedRect(6, 6, $pdf->getPageWidth() - 12, $pdf->getPageHeight() - 12, 4);
			$logo = $logoDir.'/logos/'.($company->logo ?? '');
			if (!empty($company->logo) && is_readable($logo) && !getDolGlobalInt('PDF_DISABLE_MYCOMPANY_LOGO')) {
				$pdf->Image($logo, 12, 10, 30, 22, '', '', '', false, 300, '', false, false, 0, 'CM');
			}
			$pdf->SetXY(49, 11);
			$whatsapp = ($company->socialnetworks['whatsapp'] ?? '') ?: ($company->phone_mobile ?? '');
			$channels = array_filter(array($company->phone ? 'Tel. '.$company->phone : '', $whatsapp ? 'WhatsApp '.$whatsapp : '', $company->email));
			$pdf->writeHTMLCell(153, 0, '', '', '<span style="color:#77282d;font-size:13pt;"><b>'.$encode($company->name).'</b></span><br>'
				.$encode(trim($company->address.' '.$company->zip.' '.$company->town)).'<br>'
				.'RFC '.$encode($company->idprof1).'<br>'.$encode(implode(' · ', $channels)), 0, 1);
			$headerBottom = $pdf->GetY();
			$pdf->writeHTMLCell(62, 0, 207, 11, '<div style="text-align:center;color:#77282d;">NOM-154-SCFI-2005<br><b>ORDEN DE SERVICIO</b><br><span style="font-size:14pt;">No. '.$encode($order->ref).'</span></div>', 1, 1, false, true);
			$pdf->SetY(max(33, $headerBottom + 2, $pdf->GetY() + 2));

			$html = '<table border="1" cellpadding="3" style="'.$style.'"><tr><td width="58%"><b>Razón social</b> '.$encode($customer->name ?? '').'</td>'
				.'<td width="22%"><b>RFC</b> '.$encode($customer->idprof1 ?? '').'</td><td width="20%"><b>Fecha</b> '.$date($order->date).'</td></tr>'
				.'<tr><td><b>Domicilio</b> '.$encode(trim(($customer->address ?? '').' '.($customer->zip ?? '').' '.($customer->town ?? ''))).'</td>'
				.'<td><b>Factura</b> '.$encode($fields['options_fx_invoice'] ?? '________________').'</td><td><b>Recepción</b> '.$date($fields['options_fx_received'] ?? null).'</td></tr>'
				.'<tr><td><b>Atención</b> '.$encode($contact ? $contact->getFullName($outputlangs) : '').'</td>'
				.'<td><b>Tel.</b> '.$encode($contact ? ($contact->phone_pro ?: $customer->phone) : ($customer->phone ?? '')).'</td>'
				.'<td><b>Entrega</b> '.$date(($fields['options_fx_delivered'] ?? null) ?: $order->delivery_date).'</td></tr></table><br><br>';
			$html .= '<table border="1" cellpadding="3" style="'.$style.'"><thead><tr style="'.$headingStyle.'">'
				.'<th width="8%">Cantidad</th><th width="13%">Modelo</th>';
			foreach ($agents as $label) {
				$html .= '<th width="6%" align="center">'.$label.'</th>';
			}
			$html .= '<th width="43%">Servicio y observaciones</th></tr></thead>';
			foreach (array_pad($rows, $rowsPerPage, array('', '', '', '')) as list($qty, $model, $agent, $description)) {
				$html .= '<tr nobr="true"><td width="8%" height="18" align="center">'.$encode($qty).'</td><td width="13%">'.$encode($model).'</td>';
				foreach ($agents as $code => $label) {
					$html .= '<td width="6%" align="center">'.($agent === $code ? 'X' : '').'</td>';
				}
				$html .= '<td width="43%">'.($description !== '' ? $encode($description) : '&nbsp;').'</td></tr>';
			}
			$html .= '</table>';
			$html = str_replace(array('<td', '<th '), array('<td style="border:0.3px solid #a83d42;"', '<th style="border:0.3px solid #a83d42;" '), $html);
			$pdf->writeHTML($html, true, false, true, false, '');
		}

		$box = static function ($key) use ($fields, $encode) {
			$value = $fields['options_'.$key] ?? '';
			return $value !== '' && $value !== null ? $encode($value) : '________';
		};
		$parts = '<table border="1" cellpadding="2"><tr style="'.$headingStyle.'"><td width="75%">Especificación</td><td width="25%">Piezas</td></tr>';
		$partLines = preg_split('/\R/', trim(dol_string_nohtmltag((string) ($fields['options_fx_parts'] ?? ''), 0)));
		foreach (array_pad($partLines, 4, '') as $part) {
			$columns = explode('|', $part, 2);
			$parts .= '<tr><td>'.$encode($columns[0]).'&nbsp;</td><td align="center">'.$encode($columns[1] ?? '').'&nbsp;</td></tr>';
		}
		$parts .= '</table>';
		$service = $fields['options_fx_service'] ?? '';
		$serviceOptions = array('maintenance' => 'Mantenimiento', 'recharge' => 'Recarga', 'retirement' => 'Baja');
		$serviceText = '';
		foreach ($serviceOptions as $key => $label) {
			$serviceText .= ($service === $key ? '[X] ' : '[ ] ').$label.'<br>';
		}
		$html = '<br><table nobr="true" border="1" cellpadding="4" style="'.$style.'"><tr>'
			.'<td width="23%"><b>Mangueras contra incendio</b><br>Cantidad: '.$box('fx_hoses_qty').'<br>Servicio: '.$box('fx_hoses_service').'<br>Prueba hidrostática: '.$box('fx_hoses_test').'</td>'
			.'<td width="27%"><b>Refacciones</b><br>'.$parts.'</td>'
			.'<td width="27%"><b>Extintores emergentes</b><br>Prestados: '.$box('fx_loan_out').'<br>Recolectados: '.$box('fx_loan_back').'<br>Faltantes: '.$box('fx_loan_missing').'<br>'.$serviceText.'</td>'
			.'<td width="23%"><b>Aire autónomo</b><br>Cantidad: '.$box('fx_air_qty').'<br>Servicio: '.$box('fx_air_service').'<br>Prueba hidrostática: '.$box('fx_air_test').'</td></tr></table>';
		$html = str_replace('<td', '<td style="border:0.3px solid #a83d42;"', $html);
		if (trim((string) $order->note_public) !== '') {
			$html .= '<p><b>Observaciones generales</b> '.$encode($order->note_public).'</p>';
		}
		$loanAmount = price(getDolGlobalFloat('FRACTALYX_LOAN_UNIT_DEPOSIT', 300), 0, $outputlangs);
		$html .= '<p style="font-size:8pt;">Recibí de '.$encode($company->name).' extintores emergentes de P.Q.S. ABC en calidad de préstamo por el tiempo que duren mis servicios en su taller. Me comprometo a entregarlos al recibir mis equipos. Si no los devuelvo, pagaré $'.$loanAmount.' más IVA por cada extintor.</p>';
		$html .= '<br><table nobr="true" cellpadding="2"><tr><td>________________________<br>Autorización / Nombre y firma</td>'
			.'<td>________________________<br>Recibí equipo<br>'.$encode($fields['options_fx_received_by'] ?? '').'</td><td>________________________<br>Nombre y firma</td></tr></table>';
		$pdf->writeHTML($html, true, false, true, false, '');
	}

	/**
	 * Draw the workshop document.
	 *
	 * @param TCPDF          $pdf         PDF instance
	 * @param Fichinter      $object      Intervention
	 * @param Translate      $outputlangs Document language
	 * @param Contact|string $contact     Customer contact, or an empty string
	 * @param string         $logoDir     Company document directory
	 * @return void
	 */
	protected function renderDocument($pdf, $object, $outputlangs, $contact, $logoDir)
	{
		pdf_writeLogoOrCompanyName($pdf, $outputlangs, $this->emetteur, $logoDir, 10, 10, 50, 10, 'L');
		$pdf->SetXY(65, 10);
		$pdf->SetTextColor(145, 49, 47);
		$pdf->SetFont('', 'B', 15);
		$pdf->MultiCell(204, 7, 'Orden de servicio '.$object->ref, 0, 'R');
		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetFont('', '', 9);
		$pdf->SetX(65);
		$pdf->MultiCell(204, 4, $this->emetteur->name."\n".pdf_build_address($outputlangs, $this->emetteur, $object->thirdparty, '', 0, 'source', $object), 0, 'R');
		$pdf->SetY(max($pdf->GetY() + 3, 38));

		$fields = $object->array_options ?? array();
		$customer = !empty($object->thirdparty->id) ? pdfBuildThirdpartyName($object->thirdparty, $outputlangs) : '';
		$address = !empty($object->thirdparty->id) ? pdf_build_address($outputlangs, $this->emetteur, $object->thirdparty, $contact, $contact ? 1 : 0, 'target', $object) : '';
		$invoice = $fields['options_fx_invoice'] ?? '';
		$linkedReferences = array();
		if (!$object->specimen && $object->id > 0 && $object->fetchObjectLinked() >= 0) {
			foreach (array('propal', 'facture') as $type) {
				foreach ($object->linkedObjects[$type] ?? array() as $linkedDocument) {
					$linkedReferences[$type][] = $linkedDocument->ref;
				}
			}
		}
		if ($invoice === '' && !empty($linkedReferences['facture'])) {
			$invoice = implode(', ', $linkedReferences['facture']);
		}
		$dates = array();
		foreach (array('Fecha' => $object->datec, 'Recepción' => $fields['options_fx_received'] ?? null, 'Entrega' => $fields['options_fx_delivered'] ?? null) as $label => $date) {
			$dates[] = '<b>'.$label.'</b> '.($date ? dol_print_date($date, 'day', 'tzserver', $outputlangs) : '________________');
		}

		$html = '<p>'.implode(' &nbsp; &nbsp; ', $dates).'</p>';
		$html .= '<b>Cliente:</b> '.dol_htmlentities($customer).'<br>'.dol_htmlentitiesbr($address);
		$html .= '<br><b>Factura:</b> '.dol_htmlentities($invoice ?: '________________');
		if (!empty($linkedReferences['propal'])) {
			$html .= ' &nbsp; <b>Cotización:</b> '.dol_htmlentities(implode(', ', $linkedReferences['propal']));
		}
		if ($object->ref_client) {
			$html .= ' &nbsp; <b>Referencia del cliente:</b> '.dol_htmlentities($object->ref_client);
		}

		$html .= '<br><br><table border="1" cellpadding="4" style="border-color:#91312f;"><thead><tr style="background-color:#d69c9c;">'
			.'<th width="12%">Cantidad</th><th width="23%">Modelo / capacidad</th><th width="17%">Agente extintor</th><th width="48%">Servicio y observaciones</th></tr></thead>';
		$agentLabels = array('LIMPIO' => 'Agente limpio', 'K' => 'Clase K');
		foreach ($object->lines as $line) {
			$details = $line->array_options ?? array();
			$agent = $details['options_fx_agent'] ?? '';
			$html .= '<tr><td>'.dol_htmlentities((string) ($details['options_fx_qty'] ?? '')).'</td>'
				.'<td>'.dol_htmlentities($details['options_fx_model'] ?? '').'</td>'
				.'<td>'.dol_htmlentities($agentLabels[$agent] ?? $agent).'</td>'
				.'<td>'.dol_htmlentitiesbr(dol_string_nohtmltag((string) $line->desc)).'</td></tr>';
		}
		if (empty($object->lines)) {
			$html .= '<tr><td> </td><td> </td><td> </td><td> </td></tr>';
		}
		$html .= '</table>';

		$sections = array(
			'Refacciones' => $fields['options_fx_parts'] ?? '',
			'Mangueras contra incendio' => $fields['options_fx_hoses'] ?? '',
			'Extintores emergentes' => $fields['options_fx_loan'] ?? '',
			'Aire autónomo' => $fields['options_fx_air'] ?? '',
			'Observaciones generales' => $object->description,
		);
		foreach ($sections as $label => $value) {
			if (trim((string) $value) !== '') {
				$html .= '<p><b style="color:#91312f;">'.$label.'</b><br>'.dol_htmlentitiesbr(dol_string_nohtmltag((string) $value)).'</p>';
			}
		}

		$pdf->writeHTML($html, true, false, true, false, '');
		$pdf->writeHTML('<table nobr="true" cellpadding="4"><tr>'
			.'<td>________________________<br>Autorización</td>'
			.'<td>________________________<br>Recibí equipo</td>'
			.'<td>________________________<br>Entrega del equipo</td>'
			.'</tr></table>', true, false, true, false, '');
	}
}
