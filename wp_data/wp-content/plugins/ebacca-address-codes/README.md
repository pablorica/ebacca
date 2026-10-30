# Ebacca – Address codes

Plugin que convierte el país y la provincia guardados por el registro de Gravity Forms en los códigos que espera WooCommerce (`España` → `ES`, `Segovia` → `SG`).

## Por qué existe

El registro de clientes se hace solo por Gravity Forms (`/registro/`, formulario 1). El feed de User Registration copia el campo Dirección (id 5, tipo internacional) en los metas de facturación del usuario:

| Meta | Campo GF |
|---|---|
| `billing_country` | 5.6 (País) |
| `billing_state` | 5.4 (Provincia) |

Con el tipo internacional, el país se envía como **nombre** ("España") y la provincia es **texto libre** ("Segovia", "VALENCIA", "Valencia (46)"…). WooCommerce espera **códigos**, lo que provocaba:

1. **País vacío en la ficha del cliente:** el desplegable no tiene ninguna opción con valor "España".
2. **Provincia cambiada en el primer pedido:** en el checkout, el país se rellena con España por defecto y el desplegable de provincias no encuentra el valor "Segovia", así que selecciona otra (p. ej. Alicante). El pedido se guarda con una dirección de facturación incorrecta.

En la base de datos, la mayoría de los clientes tenían el país como nombre (`España`, `Spain`, `Portugal`…) y la provincia en decenas de variantes distintas. Solo los que habían editado su dirección desde *Mi cuenta* tenían códigos. Algunos tenían incluso un correo electrónico en el campo del país.

Se detectó durante las pruebas finales de la unificación del CIF/NIF (21/10/2026), pero es un problema independiente.

## Cómo funciona

- Hook `gform_user_registered` (prioridad 20): al activarse un usuario creado por el feed, normaliza `billing_country` y `billing_state`.
- **País:** código ISO válido → se mantiene; si no, se busca por nombre en la lista de WooCommerce, más algunos alias (`Spain`, `espanya`, `Holanda`…).
- **Provincia:** se busca por código o por nombre en la lista de estados de WooCommerce para ese país, sin tener en cuenta mayúsculas, tildes, puntuación ni el texto entre paréntesis. Para España incluye alias de nombres antiguos o bilingües (Vizcaya, Gerona, Lérida, Orense, Alacant, Baleares…).
- **España sin coincidencia:** la provincia se deduce de los dos primeros dígitos del código postal.
- **Países sin lista de estados en WooCommerce:** la provincia se deja como texto libre.
- Lo que no se puede resolver no se modifica.

Las funciones (`ebacca_normalize_user_address()`, `ebacca_country_code()`, `ebacca_state_code()`…) las usa también el script de migración.

## Archivos

| Archivo | Uso |
|---|---|
| `ebacca-address-codes.php` | Plugin. Debe estar activo en producción. |
| `direcciones_migrar.php` | Script de un solo uso para corregir los clientes existentes. Solo se ejecuta con WP-CLI. No se despliega en producción de forma permanente; se sube, se ejecuta y se borra. |

## Comandos

Todos se ejecutan desde la carpeta del `docker-compose.yml`. Los informes `.tsv` se guardan en esa carpeta, en la máquina anfitriona.

### Activar el plugin

```bash
docker compose run --rm wpcli plugin activate ebacca-address-codes --allow-root
```

### Ver qué tiene guardado un usuario

```bash
docker compose run --rm wpcli user meta list <ID> --keys=billing_country,billing_state,shipping_country,shipping_state --allow-root
```

### Recuento de valores de país y provincia en todos los usuarios

```bash
docker compose run --rm wpcli eval 'global $wpdb;
foreach ($wpdb->get_results("SELECT meta_key, meta_value, COUNT(*) n FROM {$wpdb->usermeta} WHERE meta_key IN (\"billing_country\",\"billing_state\",\"shipping_country\",\"shipping_state\") GROUP BY meta_key, meta_value ORDER BY meta_key, n DESC") as $r)
  echo "$r->meta_key | $r->meta_value | $r->n\n";' --skip-plugins --skip-themes --allow-root
```

### Migración de clientes existentes

Simulación (no escribe nada):

```bash
docker compose run --rm wpcli eval-file wp-content/plugins/ebacca-address-codes/direcciones_migrar.php --skip-plugins=wordfence --allow-root > direcciones_informe.tsv
```

Aplicar (`apply` sin guiones). Usar otro nombre de archivo para no sobrescribir el informe de la simulación:

```bash
docker compose run --rm wpcli eval-file wp-content/plugins/ebacca-address-codes/direcciones_migrar.php apply --skip-plugins=wordfence --allow-root > direcciones_aplicado.tsv
```

El final del informe muestra el resumen (`Values to update`, `Unresolved`). Las líneas `UNRESOLVED` se corrigen a mano.

### Correcciones manuales (local, 30/10/2026)

Nueve usuarios que el script no podía resolver. Antes de ejecutarlo en producción, comprobar que los valores anteriores de la salida coinciden con los de esta tabla.

| Usuario | Antes | Después |
|---|---|---|
| 10 | estado `Rheinland Pfalz` | `DE-RP` |
| 323 | estado `Wurttemberg` | `DE-BW` |
| 816 | estado `Baden-Wuerttemberg` (solo facturación) | `DE-BW` |
| 30 | país = correo de la tienda, `CADIZ` | `ES`, `CA` |
| 123 | país = correo de la tienda, `CULLEREDO (A CORUÑA)` | `ES`, `C` |
| 198 | país = correo de la tienda, `Pontevedra` | `ES`, `PO` |
| 212, 299 | país = correo de la tienda, sin dirección | país vacío |
| 534 | país `Alexis@doover.es`, dirección "Colombia" | `CO` |

```bash
docker compose run --rm wpcli eval '
$fix = [
  10  => ["billing_state" => "DE-RP", "shipping_state" => "DE-RP"],
  323 => ["billing_state" => "DE-BW", "shipping_state" => "DE-BW"],
  816 => ["billing_state" => "DE-BW"],
  30  => ["billing_country" => "ES", "billing_state" => "CA", "shipping_country" => "ES", "shipping_state" => "CA"],
  123 => ["billing_country" => "ES", "billing_state" => "C",  "shipping_country" => "ES", "shipping_state" => "C"],
  198 => ["billing_country" => "ES", "billing_state" => "PO", "shipping_country" => "ES", "shipping_state" => "PO"],
  212 => ["billing_country" => "", "shipping_country" => ""],
  299 => ["billing_country" => "", "shipping_country" => ""],
  534 => ["billing_country" => "CO", "shipping_country" => "CO"],
];
foreach ($fix as $id => $metas)
  foreach ($metas as $key => $value) {
    $old = get_user_meta($id, $key, true);
    update_user_meta($id, $key, $value);
    echo "$id | $key | $old -> $value\n";
  }
' --skip-plugins=wordfence --allow-root
```

### Pedidos con la provincia equivocada

Lista los pedidos con dirección en España cuya provincia no corresponde al código postal. Solo lee.

```bash
docker compose run --rm wpcli eval '
$ids = wc_get_orders(["limit" => -1, "return" => "ids", "type" => "shop_order"]);
$n = 0;
echo "order_id\tfecha\testado\ttipo\tprovincia\tcp\tesperada\n";
foreach ($ids as $id) {
  $o = wc_get_order($id);
  $d = $o->get_date_created();
  foreach (["billing", "shipping"] as $t) {
    if ($o->{"get_{$t}_country"}() !== "ES") continue;
    $state = $o->{"get_{$t}_state"}();
    $cp    = $o->{"get_{$t}_postcode"}();
    $exp   = ebacca_es_state_from_postcode($cp);
    if ($exp && $state !== $exp) {
      echo "$id\t" . ($d ? $d->date("Y-m-d") : "") . "\t" . $o->get_status() . "\t$t\t$state\t$cp\t$exp\n";
      $n++;
    }
  }
}
WP_CLI::log("\nDiscrepancias: $n (pedidos revisados: " . count($ids) . ")");
' --skip-plugins=wordfence --allow-root > pedidos_provincia.tsv
```

## Pruebas

1. Registrar un usuario **nuevo** por `/registro/` con país España, provincia Segovia y CP 40001.
2. Activarlo como lo hace Sergio.
3. Comprobar los metas: `billing_country = ES`, `billing_state = SG`.
4. En *Usuarios → Editar*, la ficha muestra País "España" y Provincia "Segovia" en el desplegable.
5. Hacer un pedido con ese usuario: la dirección de facturación sale con España / Segovia.
6. Volver a lanzar la simulación de la migración: `Values to update: 0` y `Unresolved: 0`.

## Despliegue en producción

1. Copia de seguridad: `docker compose run --rm wpcli db export --allow-root`.
2. Subir y activar el plugin.
3. Subir `direcciones_migrar.php`, lanzar la simulación y **conservar** el informe.
4. Aplicar la migración.
5. Ejecutar las correcciones manuales, revisando los valores anteriores.
6. Lanzar la consulta de pedidos y pasar el resultado a Sergio.
7. Hacer un registro de prueba y un pedido, y borrar después el usuario de prueba.
8. Borrar `direcciones_migrar.php` del servidor.

## Limitaciones

- La provincia sigue siendo texto libre en el formulario. El plugin corrige lo que escribe el cliente, pero un valor que no coincide con nada y sin código postal español válido se queda como está. Mejora posible: sustituir el campo por un desplegable que dependa del país.
- El feed no rellena la dirección de envío (`shipping_*`). Se mantiene así a propósito.
