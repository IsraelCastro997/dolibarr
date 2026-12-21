# Ejecutar Dolibarr en Windows con XAMPP

La URL de desarrollo es [http://dolibarr.test/](http://dolibarr.test/). Apache sirve directamente el código que abres en Cursor desde `D:\proyectos\Fractalyx\dolibarr\htdocs`.

## Uso diario

1. En el panel de XAMPP, inicia **Apache** y **MySQL**.
2. Abre [http://dolibarr.test/](http://dolibarr.test/) en el navegador.
3. Edita y guarda en Cursor. Recarga la página para ver los cambios. Para probar una plantilla PDF, vuelve a generar el documento en Dolibarr.

## Configuración inicial o cambio de carpeta

1. Abre el archivo `C:\Windows\System32\drivers\etc\hosts` con permisos de administrador y añade:

   ```text
   127.0.0.1 dolibarr.test
   ```

2. Comprueba que `C:\xampp\apache\conf\httpd.conf` incluye `conf/extra/httpd-vhosts.conf`. Añade estos bloques en `C:\xampp\apache\conf\extra\httpd-vhosts.conf`. Si ya existe un VirtualHost predeterminado de XAMPP en el puerto 80, consérvalo primero y añade solo el bloque `dolibarr.test`.

   ```apache
   <VirtualHost *:80>
       ServerName localhost
       DocumentRoot "C:/xampp/htdocs"
   </VirtualHost>

   <VirtualHost *:80>
       ServerName dolibarr.test
       DocumentRoot "D:/proyectos/Fractalyx/dolibarr/htdocs"
       <Directory "D:/proyectos/Fractalyx/dolibarr/htdocs">
           Require local
           AllowOverride None
           Options FollowSymLinks
           DirectoryIndex index.php
       </Directory>
   </VirtualHost>
   ```

3. Ajusta estas variables en `htdocs/conf/conf.php`. Conserva los parámetros de tu base local. La carpeta `documents` debe existir, permitir escritura y estar fuera de `htdocs`.

   ```php
   $dolibarr_main_url_root = 'http://dolibarr.test';
   $dolibarr_main_document_root = 'D:/proyectos/Fractalyx/dolibarr/htdocs';
   $dolibarr_main_url_root_alt = '/custom';
   $dolibarr_main_document_root_alt = 'D:/proyectos/Fractalyx/dolibarr/htdocs/custom';
   $dolibarr_main_data_root = 'D:/proyectos/Fractalyx/dolibarr/documents';
   ```

4. Valida la configuración en PowerShell y reinicia Apache desde XAMPP.

   ```powershell
   & 'C:\xampp\apache\bin\httpd.exe' -t
   & 'C:\xampp\apache\bin\httpd.exe' -S
   ```

   El primer comando debe mostrar `Syntax OK` y el segundo debe listar `dolibarr.test` en el puerto 80.

Si el navegador no resuelve el nombre, revisa la entrada del archivo `hosts`. Si rechaza la conexión, revisa que Apache esté iniciado y que el puerto 80 esté disponible. Si Dolibarr informa un error de base de datos, revisa MySQL y los parámetros locales en `conf.php`.
