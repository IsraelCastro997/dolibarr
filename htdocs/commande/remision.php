<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

define('CSRFCHECK_WITH_TOKEN', 1);
require '../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';

if (!isModEnabled('order') || !isModEnabled('intervention') || !isModEnabled('fractalyxserviceorder')
	|| !$user->hasRight('commande', 'lire') || !$user->hasRight('ficheinter', 'lire') || $user->socid > 0) {
	accessforbidden();
}

$orderId = GETPOSTINT('id');
$proposalId = GETPOSTINT('propalid');
$action = GETPOST('action', 'aZ09');
$order = new Commande($db);
$orderChoices = array();
$errorMessage = '';

if ($proposalId > 0 && !$orderId) {
	$proposal = new Propal($db);
	if ($proposal->fetch($proposalId) <= 0 || $proposal->status != Propal::STATUS_SIGNED) {
		accessforbidden();
	}
	restrictedArea($user, 'propal', $proposalId);
	if ($proposal->fetchObjectLinked() < 0) {
		dol_print_error($db);
		exit;
	}
	foreach ($proposal->linkedObjects['commande'] ?? array() as $linkedOrder) {
		if ($linkedOrder->socid == $proposal->socid && $linkedOrder->status != Commande::STATUS_CANCELED
			&& restrictedArea($user, 'commande', $linkedOrder->id, '', '', 'fk_soc', 'rowid', 0, 1)) {
			$orderChoices[] = $linkedOrder;
		}
	}
	if (count($orderChoices) === 1) {
		$orderId = (int) $orderChoices[0]->id;
	} elseif (!$orderChoices && $user->hasRight('commande', 'creer')) {
		setEventMessages('Crea y valida el pedido para usar su folio en la remisión.', null, 'mesgs');
		header('Location: '.dolBuildUrl(DOL_URL_ROOT.'/commande/card.php', array('action' => 'create', 'origin' => 'propal', 'originid' => $proposal->id, 'socid' => $proposal->socid)));
		exit;
	}
}

if ($orderId > 0) {
	if ($order->fetch($orderId) <= 0) {
		accessforbidden();
	}
	restrictedArea($user, 'commande', $order->id);
	$create = $action === 'prepare' && $_SERVER['REQUEST_METHOD'] === 'POST';
	if ($create) {
		if (!$user->hasRight('ficheinter', 'creer')) {
			accessforbidden();
		}
		$db->begin();
		// Serialize creation attempts for the same order.
		$lock = $db->query('SELECT fk_statut FROM '.$db->prefix().'commande WHERE rowid = '.((int) $order->id).' FOR UPDATE');
		$lockedOrder = $lock ? $db->fetch_object($lock) : null;
		if (!$lockedOrder || $lockedOrder->fk_statut < Commande::STATUS_VALIDATED) {
			$db->rollback();
			accessforbidden();
		}
	}

	$sql = 'SELECT f.rowid FROM '.$db->prefix().'fichinter AS f';
	$sql .= ' INNER JOIN '.$db->prefix().'element_element AS e ON e.fk_target = f.rowid';
	$sql .= " WHERE e.sourcetype = 'commande' AND e.targettype = 'fichinter'";
	$sql .= ' AND e.fk_source = '.((int) $order->id).' AND f.fk_soc = '.((int) $order->socid);
	$sql .= " AND f.model_pdf = 'fractalyxremision' AND f.fk_statut <> ".Fichinter::STATUS_CANCELED;
	$sql .= ' AND f.entity IN ('.getEntity('fichinter').') ORDER BY f.rowid';
	$result = $db->query($sql);
	if (!$result) {
		if ($create) {
			$db->rollback();
		}
		dol_print_error($db);
		exit;
	}
	$existing = $db->fetch_object($result);
	if ($existing) {
		if ($create) {
			$db->commit();
		}
		header('Location: '.dolBuildUrl(DOL_URL_ROOT.'/fichinter/card.php', array('id' => (int) $existing->rowid)).'#renglones-remision');
		exit;
	}

	if ($create) {
		$remision = new Fichinter($db);
		$remision->socid = $order->socid;
		$remision->origin = 'commande';
		$remision->origin_id = $order->id;
		$remision->model_pdf = 'fractalyxremision';
		$remision->description = 'Remisión del pedido '.$order->ref;
		$remision->ref_client = $order->ref_client;
		foreach (array('fx_received', 'fx_invoice', 'fx_parts') as $key) {
			if (isset($order->array_options['options_'.$key])) {
				$remision->array_options['options_'.$key] = $order->array_options['options_'.$key];
			}
		}
		if ($order->delivery_date) {
			$remision->array_options['options_fx_delivered'] = $order->delivery_date;
		}

		$rows = array();
		$extraFields = new ExtraFields($db);
		$extraFields->fetch_name_optionals_label('fichinterdet');
		$lineFields = $extraFields->attributes['fichinterdet']['label'] ?? array();
		if (!isset($lineFields['fx_qty'], $lineFields['fx_model'], $lineFields['fx_unit_price'])) {
			$errorMessage = 'Faltan los campos de cantidad, modelo o precio de la remisión. Actualiza FractalyxServiceOrder antes de copiar el pedido.';
		}
		foreach ($order->lines as $line) {
			if ((int) $line->product_type === 9) {
				continue;
			}
			$quantity = (float) $line->qty;
			if ($quantity > 0 && floor($quantity) !== $quantity) {
				$errorMessage = 'El pedido tiene una cantidad fraccionaria. La remisión usa cantidades enteras de equipos.';
				break;
			}
			if ($quantity <= 0) {
				continue;
			}
			$rows[] = $line;
		}
		if (!$errorMessage && !$rows) {
			$errorMessage = 'El pedido no tiene renglones de productos o servicios con cantidad positiva.';
		}
		if (!$errorMessage && $remision->create($user) <= 0) {
			$errorMessage = $remision->error ?: 'No se pudo crear la remisión.';
		}
		if (!$errorMessage) {
			$contacts = $order->getIdContact('external', 'SHIPPING') ?: $order->getIdContact('external', 'CUSTOMER');
			if ($contacts && $remision->add_contact((int) reset($contacts), 'CUSTOMER', 'external') <= 0) {
				$errorMessage = 'No se pudo copiar el contacto del pedido.';
			}
		}
		if (!$errorMessage) {
			foreach ($rows as $line) {
				$description = $line->product_label ?: $line->label;
				$description = dol_concatdesc(dol_escape_htmltag((string) $description), (string) $line->desc);
				$fields = array(
					'options_fx_qty' => (int) $line->qty,
					'options_fx_model' => (string) (($line->array_options['options_fx_model'] ?? '') ?: $line->product_ref),
					'options_fx_unit_price' => price2num($line->total_ht / $line->qty, 'MU'),
					'options_fx_agent' => $line->array_options['options_fx_agent'] ?? '',
				);
				if ($remision->addline($user, $remision->id, $description, $order->delivery_date ?: dol_now(), 0, $fields) <= 0) {
					$errorMessage = $remision->error ?: 'No se pudo copiar un renglón del pedido.';
					break;
				}
			}
		}
		if ($errorMessage) {
			$db->rollback();
		} else {
			$db->commit();
			header('Location: '.dolBuildUrl(DOL_URL_ROOT.'/fichinter/card.php', array('id' => $remision->id)).'#renglones-remision');
			exit;
		}
	}
}

llxHeader('', 'Preparar remisión');
print load_fiche_titre('Preparar remisión');
if ($errorMessage) {
	print '<p class="error">'.dol_escape_htmltag($errorMessage).'</p>';
}
if ($order->id > 0) {
	print '<p>Pedido '.$order->getNomUrl(1).'</p>';
	if ($order->status < Commande::STATUS_VALIDATED) {
		print '<p>Valida el pedido para preparar su remisión.</p>';
	} elseif ($user->hasRight('ficheinter', 'creer')) {
		print '<p>Se copiarán el cliente y los renglones del pedido. Podrás revisar y corregir los datos antes de imprimir.</p>';
		print '<form method="POST" action="'.DOL_URL_ROOT.'/commande/remision.php">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="id" value="'.((int) $order->id).'">';
		print '<button type="submit" name="action" value="prepare" class="button">Crear borrador de remisión</button></form>';
	}
} elseif ($orderChoices) {
	print '<p>Selecciona el pedido para el que necesitas la remisión.</p><ul>';
	foreach ($orderChoices as $choice) {
		print '<li><a href="'.DOL_URL_ROOT.'/commande/remision.php?id='.((int) $choice->id).'">'.dol_escape_htmltag($choice->ref).'</a></li>';
	}
	print '</ul>';
} else {
	print '<p>No hay un pedido disponible para preparar la remisión.</p>';
}
llxFooter();
$db->close();
