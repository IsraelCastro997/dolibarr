# Guía de uso de Fractalyx

**Flujo de trabajo:** cliente → cotización → pedido → intervención → remisión. Si el cliente requiere factura, emítela manualmente en el SAT y guarda los archivos en la ficha correspondiente.

## Antes de empezar

Ten a la mano el nombre del cliente, su domicilio, su medio de contacto y la lista de productos o servicios con sus precios. Si un producto aún no está en el catálogo, puedes escribirlo como renglón libre. Usa la misma ficha del cliente durante todo el proceso para evitar duplicados.

## 1. Registrar al cliente

1. Entra a **Terceros** y busca al cliente por nombre o razón social.
2. Si no existe, crea un **Nuevo tercero** y márcalo como **Cliente**.
3. Captura el nombre o razón social, domicilio, teléfono y correo. Guarda la ficha.
4. Si la persona que recibe o autoriza el trabajo es distinta, agrégala desde **Contactos/Direcciones** dentro de la ficha del cliente.

## 2. Hacer la cotización

1. Ve a **Ventas → Cotizaciones → Nueva cotización**. Selecciona al cliente y, si está disponible, el contacto.
2. Captura fecha, vigencia, condiciones y forma de pago, método de envío y tiempo de entrega. Usa **Sin especificar** cuando el dato aún esté por definir.
3. Si necesitas incluir una aclaración visible en el PDF, escríbela en **Nota pública**. Usa **Nota interna** para información del equipo.
4. Pulsa **Crear borrador**. Añade los productos o servicios con cantidad, precio e IVA. Revisa los totales.
5. Pulsa **Validar cotización** y confirma. Abre **Archivos vinculados → Previsualización PDF** para revisar el documento y **Descargar PDF** para compartirlo.
6. Cuando el cliente acepte, registra la aceptación en la ficha de la cotización. La validación prepara el documento y la aceptación registra la respuesta del cliente.

La plantilla **Fractalyx** imprime actualmente el bloque de mantenimiento en todas las cotizaciones que usan ese formato. Revísalo antes de compartir una cotización de equipo nuevo.

![Ejemplo de tabla, nota y condiciones en el PDF de cotización](guia-imagenes/cotizacion-mantenimiento.png)

## 3. Crear el pedido de servicio

1. Abre la cotización aceptada y usa **Crear pedido**. Así queda vinculado con la cotización original.
2. Revisa el cliente, los productos o servicios, las cantidades y las condiciones. Guarda el borrador y pulsa **Validar** cuando el pedido esté listo.
3. Conserva el folio del pedido para localizar el trabajo, relacionar la remisión y registrar la factura si corresponde.

## 4. Registrar el trabajo y generar la nota de remisión

1. Pulsa **Preparar remisión** junto al número en la lista de pedidos o en la ficha del pedido validado. También puedes empezar desde una cotización firmada. Si aún no hay un pedido vinculado, Fractalyx te lleva a crearlo y te pide validarlo antes de preparar la remisión.
2. Pulsa **Crear borrador de remisión**. Se copian el cliente y los renglones del pedido, y el PDF usa el mismo folio que el pedido. Si vuelves a pulsar **Preparar remisión**, se abre el borrador o la remisión existente.
3. Captura la descripción del trabajo y los datos de recepción y entrega. En **Renglones de la remisión**, elige un **Producto del catálogo** o escribe una descripción libre. Completa cantidad, modelo y precio unitario según corresponda y pulsa **Añadir renglón**.
4. Usa el **lápiz** junto a un renglón para corregirlo mientras la intervención esté en borrador. Si ya la validaste, usa la acción disponible para volver a borrador antes de editar.
5. Pulsa **Generar remisión**. Abre el PDF cuyo nombre termina en **-remision.pdf** y comprueba cliente, cantidades, precios y total. Si cambiaste datos, pulsa **Generar remisión** otra vez para actualizar el archivo.
6. Imprime o entrega la remisión y conserva el acuse de recibido. Si el taller necesita un documento para registrar el trabajo, la misma ficha ofrece **Generar orden de servicio**.

![Ejemplo de renglones y espacios de recibido en la remisión](guia-imagenes/remision.png)

## 5. Registrar la factura emitida en el SAT

1. Si el cliente requiere factura, emítela manualmente en el SAT usando los datos y conceptos revisados con el cliente.
2. Descarga los archivos **XML** y **PDF** de la factura emitida.
3. En el **pedido** de Fractalyx, abre **Archivos vinculados** y adjunta el XML y el PDF. Anota el folio de factura o el UUID en una nota interna para encontrarla fácilmente.
4. Comparte con el cliente los archivos emitidos. La remisión queda como documento de entrega y el CFDI se conserva como archivo emitido en el SAT.

## Si falta una opción

| Lo que ves | Dónde continuar |
| --- | --- |
| El borrador de cotización no muestra **Validar cotización** | Añade al menos un renglón y comprueba tus permisos para validar. |
| El visor muestra **Pedido** o **Ficha intervención** | Vuelve a la ficha de la intervención y pulsa **Generar remisión**. Abre el archivo terminado en **-remision.pdf**. |
| No aparece **Intervenciones** en Ventas | Pide al administrador revisar los módulos **Intervenciones** y **FractalyxServiceOrder**, y los permisos de tu usuario. |
| El PDF todavía muestra datos anteriores | En cotizaciones, abre **Previsualización PDF** de nuevo. En intervenciones, vuelve a pulsar **Generar remisión**. |
