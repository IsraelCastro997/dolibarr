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

		$format = $this->format;
		if ($object->element === 'commande') {
			$format = array(
				getDolGlobalFloat('FRACTALYX_ORDER_PAPER_HEIGHT', 215),
				getDolGlobalFloat('FRACTALYX_ORDER_PAPER_WIDTH', 280),
			);
		}
		$pdf = pdf_getInstance($format, 'mm', $this->orientation);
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
		require_once DOL_DOCUMENT_ROOT.'/custom/fractalyxserviceorder/class/preprintedorder.class.php';
		$renderer = new FractalyxPreprintedOrder($pdf, $outputlangs);
		$renderer->render($order, $contact);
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
