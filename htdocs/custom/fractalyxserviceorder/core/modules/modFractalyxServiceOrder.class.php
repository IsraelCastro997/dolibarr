<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Adds workshop fields and a printable service order to interventions.
 */
class modFractalyxServiceOrder extends DolibarrModules
{
	/** @param DoliDB $db Database handler */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 501620;
		$this->rights_class = 'fractalyxserviceorder';
		$this->family = 'crm';
		$this->name = 'FractalyxServiceOrder';
		$this->description = 'Orden de servicio para el taller';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_FRACTALYXSERVICEORDER';
		$this->picto = 'intervention';
		$this->depends = array('modFicheinter');
		$this->module_parts = array('models' => 1);
		$this->dirs = array();
		$this->config_page_url = array();
		$this->const = array();
		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();
		$this->rights = array();
		$this->menu = array();
	}

	/**
	 * Install fields on the native intervention forms.
	 *
	 * @param string $options Activation options
	 * @return int Activation result
	 */
	public function init($options = '')
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';

		$extraFields = new ExtraFields($this->db);
		$definitions = array(
			'propal' => array(
				'fx_proposal_kind' => array('Tipo de cotización', 'select', '', array(
					'maintenance' => 'Servicio de mantenimiento',
					'equipment' => 'Venta de equipo nuevo',
				)),
			),
			'fichinter' => array(
				'fx_received' => array('Fecha de recepción', 'date', ''),
				'fx_delivered' => array('Fecha de entrega', 'date', ''),
				'fx_invoice' => array('Referencia de factura', 'varchar', '64'),
				'fx_parts' => array('Refacciones (especificación y piezas)', 'text', ''),
				'fx_hoses' => array('Mangueras (cantidad, servicio y prueba)', 'text', ''),
				'fx_loan' => array('Extintores emergentes (préstamo, recolección y faltantes)', 'text', ''),
				'fx_air' => array('Aire autónomo (cantidad, servicio y prueba)', 'text', ''),
			),
			'fichinterdet' => array(
				'fx_qty' => array('Cantidad de equipos', 'int', ''),
				'fx_model' => array('Modelo o capacidad', 'varchar', '128'),
				'fx_unit_price' => array('Precio unitario de remisión', 'price', ''),
				'fx_agent' => array('Agente extintor', 'select', '', array(
					'PQS' => 'PQS', 'CO2' => 'CO2', 'AGUA' => 'Agua', 'LIMPIO' => 'Agente limpio',
					'AFFF' => 'AFFF', 'K' => 'Clase K', 'OTRO' => 'Otro',
				)),
			),
		);

		foreach ($definitions as $element => $fields) {
			$extraFields->fetch_name_optionals_label($element);
			$position = 100;
			foreach ($fields as $key => $definition) {
				list($label, $type, $size) = $definition;
				$position += 10;
				if (isset($extraFields->attributes[$element]['label'][$key])) {
					continue;
				}
				$params = isset($definition[3]) ? array('options' => $definition[3]) : '';
				$result = $extraFields->addExtraField($key, $label, $type, $position, $size, $element, 0, 0, '', $params, 0, '', '1', '', '', '', '', 'isModEnabled("fractalyxserviceorder")');
				if ($result < 0) {
					$this->error = $extraFields->error;
					return -1;
				}
			}
		}

		require_once DOL_DOCUMENT_ROOT.'/core/lib/fractalyxorder.lib.php';
		$orderFieldsError = fractalyxEnsureOrderFields($this->db);
		if ($orderFieldsError !== '') {
			$this->error = $orderFieldsError;
			return -1;
		}

		return $this->_init(array_merge($this->documentModelQueries(true), $this->quotationDictionaryQueries()), $options);
	}

	/**
	 * Disable the module while retaining workshop records.
	 *
	 * @param string $options Deactivation options
	 * @return int Deactivation result
	 */
	public function remove($options = '')
	{
		return $this->_remove($this->documentModelQueries(false), $options);
	}

	/**
	 * Register or unregister the printable formats for the current entity.
	 *
	 * @param bool $enable Register the models after clearing old registrations
	 * @return string[] Document model queries
	 */
	private function documentModelQueries($enable)
	{
		global $conf;

		$table = $this->db->prefix().'document_model';
		$entity = (int) $conf->entity;
		$queries = array();
		foreach (array('fractalyxserviceorder' => 'Orden de servicio', 'fractalyxremision' => 'Remisión') as $name => $label) {
			$name = $this->db->escape($name);
			$queries[] = "DELETE FROM ".$table." WHERE nom = '".$name."' AND type = 'ficheinter' AND entity = ".$entity;
			if ($enable) {
				$queries[] = "INSERT INTO ".$table." (nom, type, entity, libelle) VALUES ('".$name."', 'ficheinter', ".$entity.", '".$this->db->escape($label)."')";
			}
		}
		if ($enable) {
			$queries[] = "INSERT INTO ".$table." (nom, type, entity, libelle) SELECT 'fractalyx', 'propal', ".$entity.", 'Fractalyx'"
				." WHERE NOT EXISTS (SELECT 1 FROM ".$table." WHERE nom = 'fractalyx' AND type = 'propal' AND entity = ".$entity.")";
		}

		return $queries;
	}

	/**
	 * Add the quotation choices without replacing existing dictionary entries.
	 *
	 * @return string[] Dictionary queries
	 */
	private function quotationDictionaryQueries()
	{
		global $conf;

		$entity = (int) $conf->entity;
		$entries = array(
			array('c_availability', 'FX_1A2D', 'label, active, position', "'De 1 a 2 días', 1, 15", false),
			array('c_availability', 'FX_3A5DH', 'label, active, position', "'De 3 a 5 días hábiles', 1, 16", false),
			array('c_payment_term', 'FX_ANTICIPO', 'libelle, libelle_facture, active, sortorder, type_cdr, nbjour', "'Anticipo', 'Anticipo', 1, 41, 0, 0", true),
			array('c_payment_term', 'FX_ANT_Y_ENTREGA', 'libelle, libelle_facture, active, sortorder, type_cdr, nbjour', "'Anticipo y contra entrega', 'Anticipo y contra entrega', 1, 42, 0, 0", true),
			array('c_payment_term', 'FX_ENTREGA', 'libelle, libelle_facture, active, sortorder, type_cdr, nbjour', "'Contra entrega', 'Contra entrega', 1, 43, 0, 0", true),
			array('c_paiement', 'FXDEP', 'libelle, type, active', "'Depósito', 0, 1", true),
			array('c_shipment_mode', 'FX_DOMICILIO', 'libelle, active', "'Servicio a domicilio sin costo extra', 1", true),
		);
		$queries = array();
		foreach ($entries as list($dictionary, $code, $columns, $values, $perEntity)) {
			$table = $this->db->prefix().$dictionary;
			$entityColumn = $perEntity ? ', entity' : '';
			$entityValue = $perEntity ? ', '.$entity : '';
			$entityFilter = $perEntity ? ' AND entity = '.$entity : '';
			$queries[] = "INSERT INTO ".$table." (code, ".$columns.$entityColumn.") SELECT '".$code."', ".$values.$entityValue
				." WHERE NOT EXISTS (SELECT 1 FROM ".$table." WHERE code = '".$code."'".$entityFilter.")";
		}

		return $queries;
	}
}
