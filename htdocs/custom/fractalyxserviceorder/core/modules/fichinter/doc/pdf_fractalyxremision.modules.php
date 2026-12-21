<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once __DIR__.'/pdf_fractalyxserviceorder.modules.php';

/**
 * Portrait delivery note printed from the same intervention.
 */
class pdf_fractalyxremision extends pdf_fractalyxserviceorder
{
	/** @param DoliDB $db Database handler */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->name = 'fractalyxremision';
		$this->description = 'Remisión';
		$this->documentTitle = 'Remisión';
		$this->fileSuffix = '-remision';
		$this->orientation = 'P';
	}

	/**
	 * Fill the customer, date and equipment from the intervention.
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
		$company = $this->emetteur;
		$customer = $object->thirdparty;
		$documentRef = $object->ref;
		if (!$object->specimen && $object->fetchObjectLinked() >= 0) {
			$orders = $object->linkedObjects['commande'] ?? array();
			if (count($orders) === 1) {
				$linkedOrder = reset($orders);
				$documentRef = $linkedOrder->ref;
			}
		}
		$date = ($object->array_options['options_fx_delivered'] ?? 0) ?: $object->datec;
		$phone = $contact ? ($contact->phone_pro ?: $contact->phone_mobile) : ($customer->phone ?? '');
		$address = trim(implode(' ', array_filter(array($customer->address ?? '', $customer->zip ?? '', $customer->town ?? ''))));
		$rows = array_chunk(array_values($object->lines), 16);
		if (!$rows) {
			$rows = array(array());
		}
		$pdf->SetAutoPageBreak(false);
		$total = 0;
		$hasCompleteAmounts = !empty($object->lines);
		foreach ($object->lines as $line) {
			$quantity = (float) ($line->array_options['options_fx_qty'] ?? 0);
			$unitPrice = $line->array_options['options_fx_unit_price'] ?? null;
			if ($quantity <= 0 || !is_numeric($unitPrice)) {
				$hasCompleteAmounts = false;
				continue;
			}
			$total += price2num($quantity * (float) $unitPrice, 'MT');
		}

		foreach ($rows as $page => $lines) {
			if ($page) {
				$pdf->AddPage();
			}
			if (!empty($company->logo) && is_readable($logoDir.'/logos/'.$company->logo)) {
				$pdf->Image($logoDir.'/logos/'.$company->logo, 14, 12, 29, 29, '', '', '', false, 300, '', false, false, 0, 'LM');
			}
			$pdf->SetDrawColor(190, 143, 149);
			$pdf->SetLineWidth(0.22);
			$pdf->SetTextColor(138, 49, 58);
			$pdf->SetFont('', 'B', 11);
			$pdf->MultiCell(101, 5, $company->name, 0, 'C', false, 1, 45, 11);
			$pdf->SetFont('', '', 8);
			$channels = array_filter(array($company->phone, $company->phone_mobile ? 'WhatsApp '.$company->phone_mobile : ''));
			$companyInfo = pdf_build_address($outputlangs, $company, $customer, '', 0, 'source', $object);
			if ($channels) {
				$companyInfo .= "\n".implode('   ', $channels);
			}
			$pdf->MultiCell(101, 3.5, $companyInfo, 0, 'C', false, 1, 45, 17, true, 0, false, true, 25, 'T', true);

			$pdf->SetFont('', 'B', 12);
			$pdf->MultiCell(53, 5, 'R E M I S I Ó N', 0, 'C', false, 1, 149, 10);
			$pdf->RoundedRect(149, 16, 53, 13, 1.5);
			$pdf->MultiCell(53, 12, 'No. '.$documentRef, 0, 'C', false, 1, 149, 16, true, 0, false, true, 12, 'M');
			$pdf->RoundedRect(149, 30, 53, 13, 1.5);
			$pdf->SetFont('', 'B', 8);
			foreach (array('DÍA' => 'd', 'MES' => 'm', 'AÑO' => 'Y') as $label => $format) {
				$x = 149 + array_search($format, array('d','m','Y'), true) * (53 / 3);
				$pdf->MultiCell(53 / 3, 10, $label."\n".($date ? dol_print_date($date, '%'.$format, 'tzserver', $outputlangs) : ''), 0, 'C', false, 1, $x, 31);
			}

			$pdf->SetTextColor(38, 30, 32);
			$pdf->SetFillColor(237, 207, 211);
			$pdf->RoundedRect(14, 45, 188, 27, 2, '1111', 'DF');
			$pdf->SetFont('', 'B', 9);
			$details = array(
				'CLIENTE:  '.($customer->name ?? ''),
				'DOMICILIO:  '.$address,
				'NOMBRE:  '.($contact ? $contact->getFullName($outputlangs) : '').'     TEL.:  '.$phone,
			);
			foreach ($details as $index => $detail) {
				$y = 45 + 9 * $index;
				if ($index) {
					$pdf->Line(14, $y, 202, $y);
				}
				$pdf->MultiCell(186, 9, $detail, 0, 'L', false, 1, 15, $y, true, 0, false, true, 9, 'M', true);
			}

			$widths = array(30, 23, 81, 20, 34);
			$headings = array('CANTIDAD', 'MODELO', 'DESCRIPCIÓN', 'P. UNIT.', 'IMPORTE');
			$x = 14;
			foreach ($widths as $index => $width) {
				$pdf->MultiCell($width, 8, $headings[$index], 1, 'C', false, 1, $x, 74, true, 0, false, true, 8, 'M');
				$x += $width;
			}
			$pdf->SetFont('', '', 8);
			for ($index = 0; $index < 16; $index++) {
				$line = $lines[$index] ?? null;
				$fields = $line->array_options ?? array();
				$quantity = (float) ($fields['options_fx_qty'] ?? 0);
				$unitPrice = $fields['options_fx_unit_price'] ?? null;
				$values = array(
					(string) ($fields['options_fx_qty'] ?? ''),
					(string) ($fields['options_fx_model'] ?? ''),
					dol_string_nohtmltag((string) ($line->desc ?? '')),
					is_numeric($unitPrice) ? price($unitPrice, 0, $outputlangs) : '',
					$quantity > 0 && is_numeric($unitPrice) ? price(price2num($quantity * (float) $unitPrice, 'MT'), 0, $outputlangs) : '',
				);
				$x = 14;
				foreach ($widths as $column => $width) {
					$pdf->MultiCell($width, 8.1, $values[$column], 1, $column === 2 ? 'L' : 'C', (bool) ($index % 2), 1, $x, 82 + $index * 8.1, true, 0, false, true, 8.1, 'M', true);
					$x += $width;
				}
			}

			$pdf->RoundedRect(14, 212, 188, 13, 2);
			$pdf->SetFont('', 'B', 8);
			$pdf->MultiCell(185, 5, 'CANTIDAD CON LETRA:', 0, 'L', false, 1, 15, 213);
			$pdf->MultiCell(113, 5, 'PAGARÉ', 0, 'L', false, 1, 14, 226);
			$pdf->SetFont('', '', 8.5);
			$payee = $company->name;
			$text = "Por este pagaré declaro deber y me obligo a pagar incondicionalmente a la orden de ".$payee." el día ____ del mes de ______________ del ______ la cantidad de $ __________ (__________________________) en esta ciudad o en cualquier otra que se me requiera de pago. En caso de incumplimiento este pagaré causará un interés moratorio del ____ % mensual.";
			$pdf->MultiCell(116, 4.2, $text, 0, 'L', false, 1, 14, 232);
			$pdf->SetFont('', 'B', 9);
			$pdf->MultiCell(19, 7, 'TOTAL $', 0, 'L', false, 1, 133, 229);
			$pdf->RoundedRect(151, 227, 51, 17, 2);
			if ($hasCompleteAmounts && $page === count($rows) - 1) {
				$pdf->MultiCell(49, 16, price($total, 0, $outputlangs), 0, 'R', false, 1, 152, 227, true, 0, false, true, 16, 'M');
			}
			$pdf->Line(143, 263, 202, 263);
			$pdf->MultiCell(59, 6, 'RECIBÍ (MOS)', 0, 'C', false, 1, 143, 264);
		}
	}
}
