<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Fill the existing AG Extintores stationery with variable data only.
 * Coordinates use a landscape US Letter reference, scaled to the physical sheet.
 */
class FractalyxPreprintedOrder
{
	/** @var TCPDF */
	private $pdf;

	/** @var Translate */
	private $langs;

	/** @var float */
	private $scaleX;

	/** @var float */
	private $scaleY;

	/** @var float */
	private $offsetX;

	/** @var float */
	private $offsetY;

	/** @var float Relative font size selected in the print editor */
	private $fontScale;

	/** @var bool Collect positions for the browser alignment editor */
	private $capture;

	/** @var array<int,array{page:int,text:string,x:float,y:float,width:float,height:float,fontSize:float,align:string}> */
	private $cells = array();

	/** @var float Physical pitch of the ten printed equipment rows */
	private $rowHeight = 4.315;

	/** @var int Number of ruled equipment rows on each sheet */
	private $rowCount = 10;

	/**
	 * @param TCPDF $pdf PDF instance with its first page already added
	 * @param Translate $langs Output language
	 * @param bool $capture Collect the rendered text positions for preview
	 */
	public function __construct($pdf, $langs, $capture = false)
	{
		$this->pdf = $pdf;
		$this->langs = $langs;
		$this->scaleX = $pdf->getPageWidth() / 279.4 * getDolGlobalFloat('FRACTALYX_ORDER_PRINT_SCALE_X', 1);
		$this->scaleY = $pdf->getPageHeight() / 215.9 * getDolGlobalFloat('FRACTALYX_ORDER_PRINT_SCALE_Y', 1);
		$this->offsetX = getDolGlobalFloat('FRACTALYX_ORDER_PRINT_OFFSET_X', 0);
		$this->offsetY = getDolGlobalFloat('FRACTALYX_ORDER_PRINT_OFFSET_Y', 0);
		$this->fontScale = getDolGlobalFloat('FRACTALYX_ORDER_PRINT_FONT_SIZE', 8) / 8;
		$this->capture = $capture;
	}

	/**
	 * @return array<int,array{page:int,text:string,x:float,y:float,width:float,height:float,fontSize:float,align:string}> Captured text
	 */
	public function getCells()
	{
		return $this->cells;
	}

	/**
	 * @param Commande $order Customer order
	 * @param Contact|string $contact Customer contact or an empty string
	 * @return void
	 */
	public function render($order, $contact)
	{
		$this->pdf->SetAutoPageBreak(false);
		$this->pdf->SetTextColor(0, 0, 0);
		$this->pdf->SetCellPaddings(0.5, 0, 0.5, 0);
		$this->pdf->SetFont('', '', 8);
		$this->pdf->setCellHeightRatio(1.1);

		$items = array();
		foreach ($order->lines as $line) {
			if ((int) $line->product_type === 9) {
				continue;
			}
			$options = $line->array_options ?? array();
			$description = $this->plain($line->product_label ?: $line->label);
			$notes = $this->plain($line->desc);
			if ($notes !== '' && $notes !== $description) {
				$description .= ($description !== '' ? ' - ' : '').$notes;
			}
			if ((float) $line->subprice > 0) {
				$description .= ' | P.U. $'.price($line->subprice, 0, $this->langs);
			}
			$agent = (string) ($options['options_fx_agent'] ?? '');
			if ($agent !== '' && !in_array($agent, array('PQS', 'CO2', 'AGUA', 'LIMPIO', 'AFFF', 'K'), true)) {
				$description .= ' | Agente: '.($agent === 'OTRO' ? 'Otro' : $agent);
			}
			$items[] = array(
				'qty' => (string) ($options['options_fx_qty'] ?? $line->qty),
				'model' => ($options['options_fx_model'] ?? '') ?: (string) $line->product_ref,
				'agent' => $agent,
				'text' => $description,
			);
		}
		$notes = $this->plain($order->note_public);
		if ($notes !== '') {
			$items[] = array('qty' => '', 'model' => '', 'agent' => '', 'text' => $notes);
		}

		$parts = $this->parts($order);
		$pages = $this->equipmentPages($items);
		$pageCount = max(count($pages), (int) ceil(count($parts) / 8), 1);
		for ($page = 0; $page < $pageCount; $page++) {
			if ($page > 0) {
				$this->pdf->AddPage();
			}
			$this->header($order, $contact);
			foreach ($pages[$page] ?? array() as $row) {
				$this->equipmentRow($row);
			}
			foreach (array_slice($parts, $page * 8, 8) as $index => $part) {
				$y = 138.15 + $index * 4.32;
				$this->value($part[0], 71.4, $y, 23.15, 4.1, 'L', 7.5);
				$this->value($part[1], 94.55, $y, 22.2, 4.1, 'C', 8);
			}
			$this->workshop($order);
		}
	}

	/**
	 * @param mixed $value Stored text
	 * @return string Plain printable text
	 */
	private function plain($value)
	{
		return trim(dol_string_nohtmltag((string) $value, 0));
	}

	/**
	 * @param mixed $text Value to place into an existing printed cell
	 * @param float $x Left in reference millimetres
	 * @param float $y Top in reference millimetres
	 * @param float $width Reference width
	 * @param float $height Reference height
	 * @param string $align Alignment
	 * @param float $fontSize Font size in points
	 * @return void
	 */
	private function value($text, $x, $y, $width, $height, $align = 'L', $fontSize = 8)
	{
		$text = preg_replace('/\s+/u', ' ', $this->plain($text));
		if ($text === '') {
			return;
		}
		$width *= $this->scaleX;
		$height *= $this->scaleY;
		$x = $this->offsetX + $x * $this->scaleX;
		$y = $this->offsetY + $y * $this->scaleY;
		$fontSize = min($fontSize * $this->fontScale, $height * 72 / 25.4 / 1.1);
		$this->pdf->SetFont('', '', $fontSize);
		$textWidth = $this->pdf->GetStringWidth($text);
		if ($textWidth > $width - 1) {
			$fontSize *= ($width - 1) / $textWidth;
			$this->pdf->SetFont('', '', $fontSize);
		}
		$this->pdf->MultiCell(
			$width, $height, $text, 0, $align, false, 1, $x, $y,
			true, 0, false, false, $height, 'M', false
		);
		if ($this->capture) {
			$this->cells[] = array(
				'page' => $this->pdf->getPage(), 'text' => $text, 'x' => $x, 'y' => $y,
				'width' => $width, 'height' => $height, 'fontSize' => $fontSize, 'align' => $align,
			);
		}
	}

	/**
	 * @param Commande $order Customer order
	 * @param Contact|string $contact Contact or an empty string
	 * @return void
	 */
	private function header($order, $contact)
	{
		$customer = $order->thirdparty;
		$options = $order->array_options ?? array();
		$person = $contact ? $contact->getFullName($this->langs) : '';
		$phone = $contact ? (($contact->phone_pro ?? '') ?: ($contact->phone_mobile ?? '')) : '';
		$phone = $phone ?: ($customer->phone ?? '');
		$attention = implode(' / ', array_filter(array($person, $phone)));
		$address = trim(implode(' ', array_filter(array($customer->address ?? '', $customer->zip ?? '', $customer->town ?? ''))));
		$this->value($this->date($order->date), 27.65, 53.0, 67.0, 3.2);
		$this->value($attention, 103.1, 53.0, 49.1, 3.2);
		$this->value($customer->name ?? '', 35.57, 57.4, 112.0, 3.2);
		$this->value($customer->idprof1 ?? '', 154.35, 57.4, 35.5, 3.2);
		$this->value($address, 31.41, 61.85, 158.5, 3.2);
		$this->value($options['options_fx_invoice'] ?? '', 218.7, 52.0, 40.0, 3.2);
		$this->value($this->date($options['options_fx_received'] ?? null), 218.7, 56.2, 40.0, 3.2);
		$this->value($this->date(($options['options_fx_delivered'] ?? null) ?: $order->delivery_date), 218.7, 60.65, 40.0, 3.2);
	}

	/**
	 * @param mixed $date Stored date
	 * @return string Date or empty for unfilled stationery
	 */
	private function date($date)
	{
		return $date ? dol_print_date($date, 'day', 'tzserver', $this->langs) : '';
	}

	/**
	 * Wrap without losing long words, accents or existing line breaks.
	 *
	 * @param string $text Plain text
	 * @param float $width Available physical width
	 * @return string[] Printable lines
	 */
	private function wrap($text, $width)
	{
		$this->pdf->SetFont('', '', min(8 * $this->fontScale, $this->rowHeight * $this->scaleY * 72 / 25.4 / 1.1));
		$lines = array();
		foreach (preg_split('/\R/u', $text) as $paragraph) {
			$current = '';
			foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) as $word) {
				$candidate = $current === '' ? $word : $current.' '.$word;
				if ($this->pdf->GetStringWidth($candidate) <= $width) {
					$current = $candidate;
					continue;
				}
				if ($current !== '') {
					$lines[] = $current;
					$current = '';
				}
				foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) as $character) {
					if ($current !== '' && $this->pdf->GetStringWidth($current.$character) > $width) {
						$lines[] = $current;
						$current = '';
					}
					$current .= $character;
				}
			}
			$lines[] = $current;
		}
		return $lines ?: array('');
	}

	/**
	 * @param array<int,array{qty:string,model:string,agent:string,text:string}> $items Equipment
	 * @return array<int,array<int,array{slot:int,qty:string,model:string,agent:string,text:string}>> Rows by sheet
	 */
	private function equipmentPages($items)
	{
		$pages = array();
		$page = 0;
		$slot = 0;
		foreach ($items as $item) {
			$textLines = $this->wrap($item['text'], 96.8 * $this->scaleX - 1);
			if ($slot > 0 && count($textLines) <= $this->rowCount && $slot + count($textLines) > $this->rowCount) {
				$page++;
				$slot = 0;
			}
			foreach ($textLines as $index => $text) {
				if ($slot === $this->rowCount) {
					$page++;
					$slot = 0;
				}
				$pages[$page][] = array(
					'slot' => $slot++,
					'qty' => $index === 0 ? $item['qty'] : '',
					'model' => $index === 0 ? $item['model'] : '',
					'agent' => $index === 0 ? $item['agent'] : '',
					'text' => $text,
				);
			}
		}
		return $pages;
	}

	/**
	 * @param array{slot:int,qty:string,model:string,agent:string,text:string} $row Ruled row
	 * @return void
	 */
	private function equipmentRow($row)
	{
		$y = 78.35 + $row['slot'] * $this->rowHeight;
		$this->value($row['qty'], 18.95, $y, 22.95, $this->rowHeight, 'C');
		$this->value($row['model'], 41.9, $y, 24.95, $this->rowHeight, 'C', 7.5);
		$this->value($row['text'], 161.2, $y, 96.8, $this->rowHeight);
		$agents = array(
			'PQS' => array(66.85, 15.44), 'CO2' => array(82.29, 13.66),
			'AGUA' => array(95.95, 12.07), 'LIMPIO' => array(108.02, 18.61),
			'AFFF' => array(126.63, 22.17), 'K' => array(148.8, 12.08),
		);
		if (isset($agents[$row['agent']])) {
			list($x, $width) = $agents[$row['agent']];
			$this->value('X', $x, $y, $width, $this->rowHeight, 'C');
		}
	}

	/**
	 * @param Commande $order Customer order
	 * @return array<int,array{0:string,1:string}> Parts and quantities
	 */
	private function parts($order)
	{
		$text = $this->plain($order->array_options['options_fx_parts'] ?? '');
		$parts = array();
		foreach (preg_split('/\R/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $line) {
			$columns = explode('|', $line, 2);
			$parts[] = array(trim($columns[0]), trim($columns[1] ?? ''));
		}
		return $parts;
	}

	/**
	 * @param Commande $order Customer order
	 * @return void
	 */
	private function workshop($order)
	{
		$options = $order->array_options ?? array();
		$columns = array(
			'fx_hoses_qty' => array(19.35, 138.7, 16.8), 'fx_hoses_service' => array(19.35, 147.0, 16.8),
			'fx_hoses_test' => array(19.35, 156.25, 16.8),
			'fx_loan_out' => array(121.3, 138.7, 26.8), 'fx_loan_back' => array(121.3, 147.0, 26.8),
			'fx_loan_missing' => array(121.3, 156.25, 26.8),
			'fx_air_qty' => array(214.5, 138.7, 20.4), 'fx_air_service' => array(214.5, 147.0, 20.4),
			'fx_air_test' => array(214.5, 156.25, 20.4),
		);
		foreach ($columns as $key => list($x, $y, $width)) {
			$this->value($options['options_'.$key] ?? '', $x, $y, $width, 4.7, 'C');
		}
		$services = array('maintenance' => 138.7, 'recharge' => 147.0, 'retirement' => 156.25);
		$service = $options['options_fx_service'] ?? '';
		if (isset($services[$service])) {
			$this->value('X', 172.2, $services[$service], 17.0, 4.7, 'C');
		}
		$this->value($options['options_fx_received_by'] ?? '', 111.4, 192.7, 71.5, 3.3, 'C');
	}
}
