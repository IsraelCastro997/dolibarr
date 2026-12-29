<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * @return array<string,array{label:string,default:float,min:float,max:float,step:float}> Settings supported by the print editor
 */
function fractalyxOrderPrintSettings()
{
	return array(
		'OFFSET_X' => array('label' => 'Derecha / izquierda (mm)', 'default' => 0.0, 'min' => -20.0, 'max' => 20.0, 'step' => 0.5),
		'OFFSET_Y' => array('label' => 'Abajo / arriba (mm)', 'default' => 0.0, 'min' => -20.0, 'max' => 20.0, 'step' => 0.5),
		'FONT_SIZE' => array('label' => 'Tamaño del texto (pt)', 'default' => 8.0, 'min' => 6.0, 'max' => 12.0, 'step' => 0.5),
		'SCALE_X' => array('label' => 'Escala horizontal', 'default' => 1.0, 'min' => 0.8, 'max' => 1.2, 'step' => 0.001),
		'SCALE_Y' => array('label' => 'Escala vertical', 'default' => 1.0, 'min' => 0.8, 'max' => 1.2, 'step' => 0.001),
		'PAPER_WIDTH' => array('label' => 'Ancho de papel (mm)', 'default' => 280.0, 'min' => 230.0, 'max' => 330.0, 'step' => 0.1),
		'PAPER_HEIGHT' => array('label' => 'Alto de papel (mm)', 'default' => 215.0, 'min' => 180.0, 'max' => 240.0, 'step' => 0.1),
	);
}

/**
 * @param string $key Setting suffix
 * @return string Native configuration constant
 */
function fractalyxOrderPrintConstant($key)
{
	return in_array($key, array('PAPER_WIDTH', 'PAPER_HEIGHT'), true)
		? 'FRACTALYX_ORDER_'.$key : 'FRACTALYX_ORDER_PRINT_'.$key;
}
