# Indicador de memoria de la base de datos (InfinityFree)

Documento de referencia del indicador de espacio disponible en la base de
datos, pensado para el hosting de **InfinityFree** (plan gratuito).

## Qué hace

Mide el tamaño real de la base de datos y lo compara con un presupuesto
(configurable). Cuando se supera el 70% aparece una **alerta preventiva** y
al llegar al 85% una **alerta crítica**, visible en:

- la **barra superior** (pastilla `● BD: X libres`),
- el **banner de alerta** en cualquier pantalla (se puede cerrar),
- la tarjeta **"Memoria de la base de datos"** del Inicio,
- la sección **"Memoria BD"** de *Configuración* (con el detalle por tabla).

## Dónde aparece

**Solo en InfinityFree.** El sistema detecta el hosting por el host de la
base de datos (`sqlXXX.infinityfree.com`). En Supabase, MySQL local o
cualquier otra instalación el indicador **no se muestra**.

Si necesitas verlo en otro entorno (por ejemplo, para pruebas), puedes
forzarlo con una variable en `.env`:

```ini
DB_STORAGE_INDICATOR=on     # siempre
DB_STORAGE_INDICATOR=off    # nunca
DB_STORAGE_INDICATOR=auto   # por defecto: solo en InfinityFree
```

## El presupuesto (límite)

El plan gratuito de InfinityFree da **5 GB de disco** para el sitio web y la
base de datos juntos, y **no impone un tope sólido por base de datos** (lo que
sí limita es el CPU de MySQL y los inodos). Por eso el valor por defecto es:

| Entorno | Presupuesto por defecto |
|---|---|
| InfinityFree (MySQL) | **5120 MB (5 GB)** — el disco del plan gratis |
| Supabase (PostgreSQL) | 500 MB |
| MySQL local | 400 MB |

Se puede cambiar en **Configuración → Memoria BD → Capacidad total (MB)** y
queda guardado en `settings.db_storage_limit_mb`. También por `.env`:

```ini
DB_STORAGE_LIMIT_MB=5120
```

> Si el valor guardado en `settings` existe, **manda sobre** el `.env`.

## Cómo se mide

- **MySQL**: `SHOW TABLE STATUS` (si el hosting lo restringe, cae
  automáticamente a `information_schema.TABLES`).
- **PostgreSQL**: `pg_database_size()` + `pg_total_relation_size()` por tabla.
- En InnoDB el tamaño es una **estimación** del motor; por eso la interfaz
  muestra el símbolo `(≈)` junto a los bytes ocupados.

La lectura se **cachea 5 minutos por sesión**, así que no se consulta la base
de datos en cada página.

## Alertas

| Nivel | Umbral | Qué dice |
|---|---|---|
| Óptimo | < 70% | — |
| Atención | ≥ 70% | "respalda y vigila el espacio restante" |
| Crítico | ≥ 85% | "respalda y libera espacio (bitácora, historiales y adjuntos obsoletos)" |

Los mensajes ya no hablan de "ampliar el límite del plan" porque en el plan
gratuito no hay una mejora que contratar: la salida es **liberar espacio**.

## Para actualizar en el servidor

1. Subir los archivos modificados a `htdocs` (sin tocar `.env` ni
   `storage/attachments`).
2. Si el `.sql` importado traía `db_storage_limit_mb` con otro valor, se
   corrige desde **Configuración → Memoria BD** (o se borra esa fila para
   que aplique el valor por defecto de 5 GB).
3. No requiere migraciones: no cambian las tablas.
