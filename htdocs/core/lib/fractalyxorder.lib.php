<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Native workshop fields shared by order entry, line editing and PDF printing.
 *
 * @return array<string,array<string,array{0:string,1:string,2:string,3?:array<string,string>}>> Field definitions
 */
function fractalyxOrderFieldDefinitions()
{
	return array(
		'commande' => array(
			'fx_received' => array('Fecha de recepción', 'date', ''),
			'fx_invoice' => array('Referencia de factura SAT', 'varchar', '64'),
			'fx_hoses_qty' => array('Cantidad de mangueras', 'int', ''),
			'fx_hoses_service' => array('Servicio de mangueras', 'varchar', '128'),
			'fx_hoses_test' => array('Prueba hidrostática de mangueras', 'varchar', '128'),
			'fx_parts' => array('Refacciones (una por línea: especificación | piezas)', 'text', ''),
			'fx_loan_out' => array('Extintores prestados', 'int', ''),
			'fx_loan_back' => array('Extintores recolectados', 'int', ''),
			'fx_loan_missing' => array('Extintores faltantes', 'int', ''),
			'fx_service' => array('Trabajo a realizar', 'select', '', array(
				'maintenance' => 'Mantenimiento', 'recharge' => 'Recarga', 'retirement' => 'Baja',
			)),
			'fx_air_qty' => array('Cantidad de equipos de aire autónomo', 'int', ''),
			'fx_air_service' => array('Servicio de aire autónomo', 'varchar', '128'),
			'fx_air_test' => array('Prueba hidrostática de aire autónomo', 'varchar', '128'),
			'fx_received_by' => array('Nombre de quien recibe el equipo', 'varchar', '128'),
		),
		'commandedet' => array(
			'fx_model' => array('Modelo o capacidad', 'varchar', '128'),
			'fx_agent' => array('Agente extintor', 'select', '', array(
				'PQS' => 'PQS', 'CO2' => 'CO2', 'AGUA' => 'Agua', 'LIMPIO' => 'Agente limpio',
				'AFFF' => 'AFFF', 'K' => 'Clase K', 'OTRO' => 'Otro',
			)),
		),
	);
}

/**
 * Install missing native extra fields before order actions open a transaction.
 *
 * @param DoliDB $db Database connection
 * @return string Empty on success, otherwise the setup error
 */
function fractalyxEnsureOrderFields($db)
{
	require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
	$fields = new ExtraFields($db);
	foreach (fractalyxOrderFieldDefinitions() as $element => $definitions) {
		$fields->fetch_name_optionals_label($element);
		$position = 200;
		foreach ($definitions as $key => $definition) {
			$position += 10;
			if (isset($fields->attributes[$element]['label'][$key])) {
				continue;
			}
			list($label, $type, $size) = $definition;
			$params = isset($definition[3]) ? array('options' => $definition[3]) : '';
			$result = $fields->addExtraField($key, $label, $type, $position, $size, $element, 0, 0, '', $params, $element === 'commande' ? 1 : 0, '', '-1');
			if ($result < 0) {
				// Another request may have completed the same initial setup.
				$fields->fetch_name_optionals_label($element, true);
				if (!isset($fields->attributes[$element]['label'][$key])) {
					return $fields->error ?: 'No se pudieron preparar los campos de taller del pedido.';
				}
			}
		}
	}
	return '';
}

/**
 * Group native fields into the sections printed on the workshop order.
 *
 * @param Commande $object Customer order
 * @param ExtraFields $extrafields Native field definitions
 * @param string $mode Native rendering mode
 * @return string Form sections
 */
function fractalyxOrderWorkshopForm($object, $extrafields, $mode)
{
	$groups = array(
		'Recepción del equipo' => array('fx_received', 'fx_invoice', 'fx_received_by'),
		'Mangueras contra incendio' => array('fx_hoses_qty', 'fx_hoses_service', 'fx_hoses_test'),
		'Refacciones' => array('fx_parts'),
		'Extintores emergentes' => array('fx_loan_out', 'fx_loan_back', 'fx_loan_missing', 'fx_service'),
		'Aire autónomo' => array('fx_air_qty', 'fx_air_service', 'fx_air_test'),
	);
	$html = '<div class="fx-order-workshop-groups">';
	foreach ($groups as $title => $keys) {
		$filled = $title === 'Recepción del equipo';
		foreach ($keys as $key) {
			$value = $object->array_options['options_'.$key] ?? '';
			$filled = $filled || ($value !== '' && $value !== null);
		}
		$html .= '<details class="fx-order-workshop-group"'.($filled ? ' open' : '').'><summary>'.dol_escape_htmltag($title).'</summary><table class="border tableforfield centpercent">';
		foreach ($keys as $key) {
			$html .= $object->showOptionals($extrafields, $mode, array('onlykey' => $key));
		}
		$html .= '</table></details>';
	}
	return $html.'</div>';
}
