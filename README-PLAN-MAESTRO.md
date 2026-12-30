> **F5.1 · Balance de comprobación (27/10/2026):** `#estados-financieros` muestra ESF y Estado de Resultados preliminares, rubros, Libro Mayor paginado y ahora saldos deudores/acreedores por cuenta. En Neon DEV DEMO A, 9 cuentas: movimientos Debe/Haber 21.989,3900 y saldos deudores/acreedores 21.889,3900; frontend build PASS. Pendiente ejecutar la ruta HTTP actualizada, conciliar cierres y presentación final. F5.1 sigue abierta. [Evidencia](docs/F5-REPORTES-FINANCIEROS-2026-10-26.md).

> **F4.2 · Entrada de vouchers USD (26/10/2026):** el editor permite digitar Debe/Haber en la moneda elegida y calcula PEN con aritmética decimal exacta. Captura de escritorio: USD 279.0000 × 3.758000 = PEN 1048.4820 en cada lado, diferencia cero. El usuario confirmó `JournalEntryTest` **7/7 PASS (8549 aserciones)**, incluido un POST de prueba USD que verifica los valores persistidos. Pruebas frontend dirigidas 28/28 y build PASS al implementar la conversión. La captura muestra el editor antes del envío: aún falta comprobar un POST USD desde esa pantalla y las condiciones de aceptación de F4.2. Avance global **8/32 (25%)**, sin cerrar F4.2.

> **F3.3 · Dimensiones estrictas por cuenta (24/10/2026):** la cuenta habilita/exige centro, anexo, área organizativa o flujo, sin selecciones voluntarias. Migración `2026_10_24_120000_add_account_requires_company_area` **[28] Ran** según ejecución del usuario. Laravel Unit **5/5 PASS (28 aserciones)** y Feature **10/10 PASS (81 aserciones)**; frontend **37/37 PASS**. Build detectó TS2741 (faltaba `requires_company_area` en `useAccountTree.ts`); **corregido en `main`, pendiente repetir build y tests frontend después del commit**. Diagnóstico de configuración local PASS sin SQL. F3.3 continúa abierta; aceptación visual, FK/concurrencia y otros maestros pendientes. [Evidencia y aceptación](docs/F3-3-AREAS-EN-PARTIDAS.md). Avance: **8/32 (25%)**.

> **F3.3 · Anexos en partidas (24/10/2026):** implementados selector por partida, validación por tipo de cuenta/empresa/estado, referencia histórica y copia en extorno. Frontend **30/30 pruebas y build PASS**; Feature **4/4 PASS, 29 aserciones (144,19 s)** según ejecución manual del usuario. Unit PHP y aceptación visual completa pendientes. [Instalación, alcance y aceptación](docs/F3-3-ANEXOS-EN-PARTIDAS.md). Avance oficial sin cambios: **8/32 (25%)**.

> **F3.3 · Anexos DEMO (26/10/2026):** siete terceros por cada una de DEMO A, B y C en Neon DEV: cuatro sociedades con RUC público verificado y tres personas ficticias con DNI sintético. 21 inserciones y 21 eventos de auditoría con documento enmascarado; segunda ejecución idempotente. [Fuente, alcance y verificación](docs/F3-3-ANEXOS-DEMO-NEON.md). F3.3 continúa abierta; avance **8/32 (25%)**.

# Plan maestro, hoja de ruta e hitos — Sistema Contable

> **Documento rector vigente · Actualizado 26/10/2026 · Versión 2.12**  
> Repositorio: `jwichpas/contabilidad` · Rama única: `main` · Base de desarrollo: **Neon PostgreSQL 18 / contabilidad-dev**.
>
> **Avance verificable: 8/32 actividades completas (25%).** El checklist de la [sección 10](#10-checklist-de-seguimiento) es la **fuente única** del conteo. Se distinguió expresamente entre una prueba/subetapa aprobada y una actividad amplia todavía pendiente.
>
> **Fase 1 validada técnicamente en Neon DEV.** El motor POST, extornos, analítica 94/95/79 y aislamiento ACTIVE+RLS fueron probados manualmente (F2.3b–F2.3h). **F2.2 ha quedado cerrada con pruebas de idempotencia HTTP en Neon DEV**, mientras **F2.3 completada:** POST/extornos y cierres/reaperturas/bloqueos bajo prueba HTTP, concurrencia de dos conexiones y apertura real con auditoría comprobada en Neon DEV. F3.2 dispone de 3.401 plantillas PCGE y 3 empresas DEMO con planes operativos de seis dígitos.
>
> **F2.2 (22/10/2026):** se publicaron migración aditiva `journal_post_idempotency`, servicio de recibos inmutables por empresa/usuario, respuestas HTTP 201/200/409, reutilización controlada de clave UUID en Vue y pruebas Docker PG18 ampliadas de 19 a 20 migraciones. **Docker PG18 y Vue (16/16 tests, typecheck y build) APROBADOS; migración aditiva Laravel aplicada y verificada en Neon DEV (22 migraciones, recibos FORCE RLS).** **HTTP 201/200/409 probado en Neon con app_backend/Sanctum**, extorno, RLS y ROLLBACK; sin recibos ni asientos persistidos. **F2.2 APROBADA**. Nota operativa: CACHE_STORE, SESSION_DRIVER y QUEUE_CONNECTION ya fueron configurados y su diagnóstico local terminó PASS; los ensayos integradores también mantienen drivers temporales en memoria. [Plan y comandos](docs/F2-2-IDEMPOTENCIA-POST.md).
>
> **Decisión: NO utilizar GitHub Actions.** Los dos workflows fueron retirados de `main`; las pruebas se ejecutan **manualmente** en Windows/PowerShell/PHP/Neon DEV y PostgreSQL Docker desechable. Procedimiento y resultados en [Validación manual y evidencias](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md). **No hay habilitación automática de matrices ni uso de datos reales.**
>
> **Línea base histórica del 22/10/2026:** **24 migraciones**, **4 empresas** (tres DEMO y TRANSPORTES URVISUR EIRL, ID 4, alta HTTP 201 confirmada), **9 membresías**, **3 matrices DRAFT / 0 ACTIVE**. La nueva empresa tiene 2.966 cuentas PCGE (1.214 operativas de seis dígitos), 2 monedas, 6 áreas, 9 flujos NIC 7, dos códigos tributarios y una auditoría de alta. El período DEMO A enero 2026 sigue OPEN; cero asientos registrados. **Rendimiento POST de 45,97 s y un macrosector incoherente en la actividad de empresa 4 permanecen como incidencias documentadas.**
>
> **Última evidencia 23/10/2026 (Neon DEV):** F3.5 con COMMIT del primer asiento ficticio **ID 52**, empresa 4: octubre 2026 OPEN, una tasa FX, un recibo idempotente y dos auditorías nuevas. Comprobación post-COMMIT PASS. F3.4 fue reversible con ROLLBACK. F3.3 comprobó 2.966 cuentas, 1.214 operativas. El onboarding reversible F3.1 más reciente midió **17,43 s / 52 SQL** (cumplió objetivo orientativo menor de 25 s). **Sector CIIU 4923 corregido** a TRANSPORTE_LOGISTICA con PUT HTTP 200, COMMIT y auditoría ID 83; verificación independiente SELECT en Neon DEV comprobó antes/después, fiscalidad EIRL/RMT, PCGE y asiento ID 52 intactos. **F3.1 aprobada; F3.3 maestros continúa pendiente.**
>
> El registro de notas históricas que antes se acumulaba en el encabezado y debajo del checklist fue preservado en [Historial del plan](docs/HISTORIAL-PLAN-MAESTRO-2026-10.md). Los estados antiguos del archivo no reemplazan el estado vigente.


**Avance F6 de catálogos — 25/10/2026.** Las referencias globales son de solo lectura: catálogos SEE y ubigeo INEI, tablas PLE Anexo 3 y la Tabla 8 SUNAT tienen procedencia, espacio de códigos y versiones independientes; las preferencias de monedas, unidades y países por empresa no modifican la fuente global. La API y las vistas de consulta permiten elegir edición, buscar localmente en la tabla y mostrar códigos históricos con advertencias. El usuario reportó en Termux las migraciones de Tablas PLE 27, 28 y 30 como DONE y `SeeReferenceSourceTest` + `SeeReferenceCatalogTest` como **50 pruebas PASS, 618 aserciones**. Las Tablas 27, 28 y 30 corresponden a la edición histórica 2015, no acreditan aplicabilidad normativa individual en 2026. [Inventario técnico y fuente por tabla](backend/database/reference_data/README-SEE.md). Esta evidencia aporta a F6.1 pero **no la cierra**; el conteo sigue 8/32.

**Avance F6 confirmado por el usuario · 25/10/2026:** las migraciones PLE `2026_10_25_200000`, `210000` y `220000` terminaron DONE en DEV. `SeeReferenceSourceTest` y `SeeReferenceCatalogTest` pasaron **60/60 pruebas, 705 aserciones** (384,54 s). Así quedan instaladas las tablas PLE 31 (44 tipos de renta), 34 (1.627 posiciones en ocho sectores con repeticiones conservadas) y 35 (273 países SUNAT de cuatro dígitos), sin mezclarlas con SEE/SIRE. El frontend mantiene `pnpm build` y `pnpm test:unit` **53/53 PASS** localmente. Las descripciones resumidas de 31 y extraídas de 34 requieren cotejo individual; la captura de 35 no certifica vigencia por código. **F6.1 sigue abierta** por aplicabilidad normativa, reglas operativas, archivos PLE y aceptación integral. **F4.2 en progreso:** el borrador del editor único se descarta al cambiar empresa y se ignoran respuestas tardías del tenant anterior. Durante POST se bloquean las ediciones y los envíos simultáneos; la conversión bimoneda reconcilia el residuo exacto de redondeo de cuatro decimales y rechaza partidas extranjeras que redondean a cero. Las capturas móviles revelaron una tabla dividida horizontalmente y un aviso de descuadre pese a faltar un anexo: un solo formulario de partida y una tabla/lista de partidas agregadas implementados, con validaciones contextuales y estado diferenciado. El buscador de cuentas usa un diálogo opaco y desplazable en móvil y fondo sólido en escritorio. Frontend build y **53/53 pruebas PASS** localmente. Primer POST real de DEMO A `10-00001` verificado en Neon DEV: dos partidas en la misma cuenta. El segundo asiento `10-00002` quedó `POSTED` con cuatro cuentas distintas y un anexo, S/ 19 120.0000 y USD 5 087.8127 por lado. El selector de terceros usa un diálogo opaco en móvil y el editor, historial, sesión y anexos muestran estados de carga; build y 53/53 pruebas frontend PASS. [Evidencia](docs/F4-2-CAMBIO-DE-EMPRESA-EDITOR.md). El usuario observó que al seleccionar DEMO B la interfaz esperaba a que concluyera el POST del asiento. Neon DEV verificó `10-00003` en DEMO A (`POSTED`, dos cuentas), sin atribuirlo a B. Ahora B se muestra enseguida, el contenido queda bloqueado hasta validar la membresía y un fallo restaura A; una solicitud anterior conserva su `X-Company-Id`. Se avisa cuando el cambio coincide con un POST. Build y **54/54 pruebas frontend PASS**, incluida la conmutación con respuesta HTTP diferida. Nueva captura móvil durante el guardado: DEMO B aparece en pantalla mientras se verifica acceso; el `POST 201` persistió `10-00004` en DEMO A (`id 112`, dos cuentas y S/ 600.5000 por lado). La espera se explicó con aviso y skeletons; las respuestas tardías de la vista antigua se invalidan al desmontarla. Build y 54/54 pruebas frontend PASS. Persisten aceptación visual móvil, redondeo y prueba extremo a extremo de cambio durante POST; el log muestra aproximadamente 9 s en switch y 10 s en bootstrap, pendientes de diagnóstico de latencia. Avance global **8/32 (25%)**.

## Avance F3.2–F3.3 — 23/10/2026

- **Centros de costo F3.3:** API auditada y pantalla `#centros-costo` implementadas. Preservan destinos con movimientos/rutas y bloquean desactivación en matrices DRAFT/ACTIVE. Frontend 27/27 y build PASS; Feature PostgreSQL aprobada (10/10, 105 aserciones); aceptación funcional Vue completa pendiente. [Contrato y comandos](docs/F3-3-CENTROS-COSTO.md). Sin nuevas migraciones ni cambio del contador 8/32.

- **F3.2 aislamiento tenant:** validación manual en Neon DEV por el usuario, `php artisan test --testsuite=Feature --filter=Tenant`: **19/19 PASS, 78 aserciones**. También `CompanySetupAndCatalogsTest` 6/6 (44 aserciones), `TenantIsolationTest` 5/5 (15) y `TenantContextNestedTest` 3/3 (20).
- **F3.3 empresa persistente:** el onboarding HTTP ya creó la empresa ficticia ID 4, documentada en la línea base. En lugar de duplicarla, se agregó el ensayo **solo lectura** `backend/scripts/phase3-neon-persistent-company-verify.php`. Comprobará la configuración persistida, PCGE operativo a seis dígitos, membresía ADMIN, RLS y conservación de los datos preexistentes.
- **F3.3 validada manualmente el 23/10/2026:** `php -l` sin errores; `--plan` correcto; `--verify=contabilidad-dev` PASS: empresa ID 4 con ADMIN, settings, monedas, CIIU, tributos, áreas, flujos, auditoría, **2.966 cuentas (1.214 operativas de seis dígitos)**, RLS bloquea lectura de empresa ajena, **0 asientos**, baseline preservado. Esta verificación es de solo lectura.
- **No cerrar F3 global aún:** F3.1 ha sido aprobada tras corregir y auditar el macrosector CIIU 4923 (auditoría ID 83), y el primer asiento ID 52 quedó persistido mediante HTTP (F3.5). **F3.3 maestros, escenarios integrales y aceptación visual Vue siguen pendientes.**
- Mantener el conteo del checklist como fuente única: este ensayo añade cobertura, **no aprueba automáticamente una actividad general**.

---

## Validación F3.4 — 23/10/2026

- **PASS manual Neon DEV:** `php -l scripts/phase3-neon-first-journal-http.php`, `--plan` y `--probe=contabilidad-dev`.
- Empresa persistente ID 4: apertura HTTP 201 del período; POST HTTP 201 de primer asiento bimoneda, idempotencia 200/409; una auditoría y un recibo, constraints comprobadas.
- **ROLLBACK confirmado:** sin persistir períodos, asientos, tipos de cambio, recibos ni auditorías nuevos. Baseline preservado.
- **Alcance histórico de F3.4:** fue una prueba reversible que por sí sola no dejó asientos. **Posteriormente F3.5 sí persistió el asiento ID 52 por HTTP.** Siguen pendientes validación del recorrido visual Vue y maestros F3.3; la corrección sector/CIIU se completó posteriormente mediante HTTP PUT y auditoría 83. El onboarding reversible ya alcanzó 17,43 s en el ensayo posterior.
- Este hito no modifica automáticamente el contador oficial de 32 actividades del checklist.

---

## Cierre F3.1 — Sector CIIU 4923 corregido y verificado · 23/10/2026

- **Evidencia de ejecución local:** PHP lint PASS, `--plan` PASS y `phase3-neon-correct-company-sector.php --probe=contabilidad-dev` HTTP 200 PASS + auditoría antes/después + ROLLBACK; `--apply=contabilidad-dev` HTTP 200 PASS, **COMMIT** y auditoría **ID 83**.
- **Verificación independiente de solo lectura (Neon DEV, rama `contabilidad-dev`):** empresa 4, sector `TRANSPORTE_LOGISTICA` para CIIU `4923`, exactamente una actividad principal, auditoría 83 con transición `COMERCIAL` → `TRANSPORTE_LOGISTICA`, asiento contable ID 52 preservado; 2.966 cuentas y 1.214 operativas de seis dígitos.
- Se ratificaron **EIRL/RMT**, tipo SUNAT 07, una membresía ADMIN, PEN/USD, tributos 1011/3031, 6 áreas, 9 flujos y auditoría del onboarding. El último ensayo reversible del alta midió 17,43 s / 52 SQL.
- La **actividad F3.1 del checklist queda aprobada**: su alta, validaciones, rendimiento medido y corrección auditable del caso persistido tienen evidencia. No ejecutar otra vez `--apply`; `--verify` permanece como comprobación read-only opcional.
- **No confundir con Fase 3 aprobada globalmente:** aún falta la actividad F3.3 de maestros y escenarios completos.

---

## F3.5 — Primer asiento ficticio persistente (COMMIT validado el 23/10/2026)

- Publicado `backend/scripts/phase3-neon-first-journal-persist.php` para reutilizar el contrato HTTP validado F3.4 con comando explícito `--apply=contabilidad-dev`.
- `--plan` no conecta a la base ni escribe datos. `--apply=contabilidad-dev` **confirma (COMMIT)** una apertura de período octubre 2026, un asiento PEN/USD en empresa 4, tipo de cambio, recibo idempotente y auditoría, tras comprobar las restricciones y respuesta HTTP. Nunca ejecutar en producción.
- Antes de iniciar, exige empresa 4 activa con ADMIN, cero asientos y sin período octubre 2026. Tras escribir, verifica diferencias contra el baseline. En errores previos al COMMIT ejecuta rollback. Si falla la comprobación después del COMMIT, **no reintentar** sin inspeccionar los datos.
- **Validación manual confirmada:** lint PHP PASS, modo plan PASS y `--apply=contabilidad-dev` PASS con `[COMMIT]` del **asiento ID 52**. La comprobación POST-COMMIT confirmó 1 período, 1 asiento con partidas, 1 FX, 1 recibo y 2 auditorías. **No volver a ejecutar este comando:** está diseñado para una sola alta. F3.4 fue un ensayo reversible realizado antes de este COMMIT.
- La prueba no certifica la interfaz Vue ni todos los maestros; la puerta F3 global permanece abierta.

---

## 1. Propósito, alcance y principios

**Objetivo:** evolucionar el sistema actual hacia un ERP contable peruano multiempresa, seguro, bimonetario, confiable para la operación diaria, conforme a los requerimientos aplicables de SUNAT/PCGE/NIIF y con un frontend profesional.

**Proyecto de destino, exclusivamente:**
- GitHub: [jwichpas/contabilidad](https://github.com/jwichpas/contabilidad), rama `main`.
- Supabase: **contabilidad-database**, referencia `bnjwxphwtkhblvhsnylj`.
- Arquitectura existente: **Laravel 11 + PHP / Laravel Sanctum**, **Vue 3 + TypeScript + Tailwind CSS 4**, **PostgreSQL (Supabase)**.
- **No confundir ni mezclar** este proyecto con `Nexus-contable` / `Nexus Contable Dev`.

**Principios obligatorios:**
1. Preservar el proyecto existente y mejorar incrementalmente; no reescribir Laravel/Vue sin una justificación documentada.
2. Usar `main` como rama de trabajo solicitada; no crear ramas por defecto. Los cambios deben ser pequeños, probados y trazables.
3. **Laravel es el único gestor del esquema:** toda creación o modificación de tablas, columnas, índices, constraints, triggers, vistas, RLS y funciones SQL debe vivir en una migración nueva de `backend/database/migrations/`, ejecutada con Artisan y con plan de respaldo/reversión. **No hacer DDL de cambios funcionales directamente en Supabase.** Consultar [política de BD](docs/ARQUITECTURA-BD-LARAVEL.md).
4. Aislamiento estricto por empresa en consultas, relaciones y accesos. Nada de secretos o tokens privilegiados en el frontend.
5. Libro Diario como fuente de verdad; toda rectificación contable mediante flujo autorizado y trazable, no por edición destructiva.
6. Precisión monetaria decimal exacta de extremo a extremo; nada de `float`/`double` para importes o tipos de cambio.
7. Cumplimiento normativo **versionado por fecha de vigencia y tipo de contribuyente**. No asumir que una norma citada en el README está vigente sin verificarla.
8. No declarar una fase completada por existencia de archivos: requerir pruebas, evidencia, revisión contable y aprobación.

### Alcance funcional final

- Empresas, usuarios, roles, permisos, parámetros fiscales, monedas y maestros.
- Plan de cuentas PCGE versionado, cuentas de movimiento, dimensiones contables y centros de costos.
- Motor de asientos, subdiarios, CUO, partida doble, tipos de cambio, extornos, cierres y auditoría.
- Libro Diario, Mayor, Balance de Comprobación, estados financieros y reportes.
- Cuentas por cobrar/pagar, caja/bancos y conciliación bancaria.
- Catálogos SUNAT correctos para libros electrónicos, PLE, RCE/RVIE y conciliación SIRE según obligatoriedad.
- NIIF completas y NIIF para PYMES mediante reglas y configuraciones aplicables; activos fijos, diferencias contable-fiscal e impuesto diferido.
- Frontend responsive orientado a digitación intensiva, integración API, automatización de pruebas y despliegue controlado.

**Fuera del alcance de esta hoja de ruta:** una reescritura de stack, mezclar datos de otro repositorio o realizar cambios en producción sin controles. Integraciones adicionales podrán priorizarse luego con aprobación.

---

## 2. Línea base observada (revisión previa; pendiente de ratificación en Fase 0)

Esta información se documenta para no perder los hallazgos, **no** como certificación definitiva del estado del sistema.

| Dimensión | Evidencia observada |
|---|---|
| Repositorio | `jwichpas/contabilidad`, rama `main`; frontend y backend separados |
| Base de datos | `contabilidad-database`, PostgreSQL; 31 tablas del esquema `public` |
| Migraciones | 14 registradas en la base de datos |
| Datos de prueba | 1 empresa; 1 usuario; 1,764 cuentas de empresa; 3,401 plantillas PCGE; 2 asientos y 4 líneas |
| Seguridad | 18 tablas `public` con RLS deshabilitado; verificar y corregir grants públicos |
| Rendimiento | 17 claves foráneas sin índice de soporte reportadas; 8 índices sin uso observado (no eliminarlos precipitadamente) |
| SQL | 5 funciones reportadas con `search_path` mutable |
| Contexto tenant | `SetTenantContext.php` usa `set_config(..., false)`; requiere revisar alcance de sesión/transacción y conexión |
| Precisión | `CreateJournalEntryController.php` usa conversiones `float`/`number_format` pese al contrato de precisión decimal |
| Concurrencia | Correlativo del asiento generado mediante `COUNT + 1`, sujeto a carreras |
| Contabilidad | Existen migración, controlador y servicio de POST de asientos; sus garantías deben probarse, no presumirse |
| UI | Existen vistas Vue para plan de cuentas, asientos y tipos de cambio; falta validación funcional end-to-end |

**Riesgo de máxima prioridad:** las tablas `users`, `companies`, `personal_access_tokens` y otras sin RLS presentan privilegios amplios otorgados a `anon`/`authenticated` en PostgreSQL. Se requiere diseñar `REVOKE`, RLS y políticas apropiadas **sin bloquear** Laravel ni el rol restringido `app_backend`. No ejecutar una activación masiva de RLS sin plan de autorización y pruebas.

---

## 3. Hoja de ruta general

Duración indicativa: **32 semanas (~8 meses) para un equipo pequeño**, con solapamientos controlados. No son fechas comprometidas. La **Fase 0 comenzó el 2026-10-19**; las ventanas S1–S32 son estimaciones y se reajustarán según los resultados.

| Fase | Nombre | Prioridad | Ventana estimada | Duración | Estado |
|---|---|---|---|---|---|
| **0** | Diagnóstico y línea base | Inmediata, previa a cambios | S1 | 1 sem. | 🟡 En progreso |
| **1** | Seguridad, autenticación y multiempresa | Crítica | S2–S3 | 2 sem. | 🟡 Actividades validadas en DEV; hito formal abierto |
| **2** | Integridad y motor contable | Crítica | S4–S6 | 3 sem. | 🟡 Actividades completas; hito formal abierto |
| **3** | Empresas, PCGE y maestros | Alta | S7–S9 | 3 sem. | 🟡 En progreso (2/3 actividades) |
| **4** | Modernización UX/UI | Alta | S9–S12 | 4 sem. | 🟡 En progreso; aceptación integral pendiente |
| **5** | Libros y operación contable | Alta | S12–S17 | 6 sem. | ⬜ No iniciada |
| **6** | SUNAT, PLE y SIRE | Alta | S17–S22 | 6 sem. | 🟡 Catálogos en progreso; 0/4 actividades cerradas |
| **7** | Estados financieros, NIIF y activos fijos | Alta | S21–S29 | 9 sem. | ⬜ No iniciada |
| **8** | Calidad final, preview y despliegue | Final | S29–S32 | 4 sem. | ⬜ No iniciada |

**Dependencias:** Fase 1 depende de la línea base F0; F2 de la seguridad F1; F3 de contratos y motor F2. Las tareas de interfaz F4 pueden solaparse con F3 sin integrar funciones no estabilizadas. SUNAT F6 depende de la trazabilidad contable F5. Los informes y NIIF F7 pueden comenzar parcialmente durante F6 si los libros base están conciliados. F8 requiere criterios de aceptación de las fases comprometidas.

### Gantt orientativo (32 semanas)

```text
Semanas     01 02 03 04 05 06 07 08 09 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30 31 32
F0          ██
F1             ██ ██
F2                   ██ ██ ██
F3                            ██ ██ ██
F4                                  ██ ██ ██ ██
F5                                           ██ ██ ██ ██ ██ ██
F6                                                          ██ ██ ██ ██ ██ ██
F7                                                                      ██ ██ ██ ██ ██ ██ ██ ██ ██
F8                                                                                              ██ ██ ██ ██
```

La tabla de ventanas prevalece si la tipografía del Gantt no se visualiza exactamente alineada.

---

## 4. Fases detalladas y criterios de salida

### FASE 0 — Diagnóstico, inventario y línea base (1 semana)

**Objetivo:** establecer estado verificado, riesgos, dependencias y pruebas iniciales antes de modificar el sistema.

**Trabajo:**
- Inventariar tablas, vistas, índices, funciones, triggers, roles, grants y políticas RLS del proyecto Supabase correcto.
- Comparar migraciones del repositorio con las 14 migraciones registradas y verificar **sin destruir datos** restricciones, triggers, RLS y esquema de la única base de desarrollo. Reconstruir desde cero sobre esta base no está permitido.
- Inventariar controladores, endpoints, servicios, vistas, tests y dependencias.
- Ejecutar y registrar resultados de `composer test`, análisis estático/lint, `pnpm build` y `pnpm typecheck` (si el entorno lo permite).
- Verificar posibilidad de respaldo y recuperación de la **única base Supabase de desarrollo** y emplear datos ficticios, pruebas SQL de solo lectura y tests con transacciones/rollback. **No crear base aislada** (decisión del usuario).
- Revisar vigencia normativa del PCGE 2019/2026, NIIF 18/19, PLE y SIRE en fuentes oficiales.
- Clasificar funcionalidades en **implementadas y probadas / implementadas sin validar / parciales / pendientes**.

**Entregable:** diagnóstico versionado, matriz de riesgos, línea base de tests, inventario de datos y orden de correcciones.

**Puerta F0:** arquitectura y riesgos críticos identificados, recuperación evaluada y baseline reproducible no destructivo en la **base de desarrollo única**. No ejecutar migraciones destructivas, `migrate:fresh` ni borrados en la base activa. Las medidas urgentes de manejo de secretos pueden adelantarse si son necesarias para reducir exposición.

### FASE 1 — Seguridad, autenticación y aislamiento multiempresa (2 semanas)

**Objetivo:** impedir exposición indebida y accesos cruzados de datos.

**Trabajo:**
- Segmentar tablas expuestas/no expuestas; revocar permisos de `anon` y `authenticated` donde sean innecesarios.
- Definir y probar RLS para las 18 tablas identificadas, según su rol (privada, catálogo público o dato de empresa); evitar políticas genéricas permisivas.
- Endurecer `users`, `companies`, `personal_access_tokens`; proteger secretos, contraseñas, claves y tokens.
- Revisar la interacción de `SetTenantContext`, `set_config`, `app_backend`, transacciones y pool de conexiones.
- Revisar `SECURITY DEFINER`, `search_path`, permisos `EXECUTE` y políticas para tablas con `company_id`.
- Implementar autorización por rol y empresa (administrador, contador, asistente, auditor, consulta).
- Pruebas negativas: empresa A no lee/escribe empresa B, incluidas relaciones y solicitudes directas API.
- Verificar que Laravel y los trabajos asíncronos conservan su acceso legítimo tras el endurecimiento.

**Entregable:** migraciones de seguridad, pruebas de aislamiento y matriz de acceso a datos.

**Puerta F1:** cero vías conocidas de lectura/escritura anónima indebida, acceso tenant validado, pruebas de autenticación y autorización aprobadas.

### FASE 2 — Motor contable exacto, concurrente y auditable (3 semanas)

**Objetivo:** asegurar partida doble, idempotencia y trazabilidad antes de ampliar módulos.

**Trabajo:**
- Quitar conversiones a `float` y redondeos ambiguos de importes y tasas en controlador/servicio/API; usar strings decimales + BCMath y `NUMERIC`.
- Reemplazar `COUNT + 1` por correlativos seguros bajo concurrencia, transacciones y restricciones únicas.
- Incorporar clave idempotente por operación para impedir duplicación por reintentos.
- Auditar `PostJournalEntryService`, orden de persistencia, triggers diferidos, estado de periodos y consistencia de operaciones auxiliares.
- Consolidar flujo de borrador → revisión/validación → POST → extorno, con autorización y auditoría, sin editar asientos asentados.
- Modelar subdiarios, CUO, referencia documental, origen, periodo y numeración oficial donde corresponda.
- Validar cuentas operativas, partida doble, dimensiones obligatorias, moneda funcional, tipo de cambio y operación de extorno.
- Probar simultaneidad, recuperaciones por fallos, casos límite de redondeo y saldos en MN/ME.

**Entregable:** motor de contabilización probado y contratos de API estables.

**Puerta F2:** ninguna duplicación en pruebas concurrentes; ninguna transacción desbalanceada o parcial; todos los casos críticos de precisión y extorno cubiertos por tests.

### FASE 3 — Alta de empresas, PCGE y datos maestros (3 semanas)

**Objetivo:** configurar una empresa sin scripts manuales.

**Trabajo:**
- Wizard de empresa: identificación fiscal, **persona natural/jurídica y forma legal**, **régimen NRUS/RER/RMT/General según elegibilidad**, **sector/subsector y CIIU Rev. 4** (una actividad principal y varias secundarias), ejercicio, ingresos/UIT, parámetros, moneda funcional y secundarias. Especificación: [perfil de empresa y libros SUNAT](docs/F3-EMPRESAS-SECTORES-Y-LIBROS-SUNAT.md).
- Selección y copia de plantilla PCGE por empresa, manteniendo matrices globales inmutables.
- Cuentas agrupadoras sin movimiento y cuentas operativas con granularidad de 6 dígitos o superior configurable.
- Reglas por cuenta: requerir o no entidad, área, centro de costos, banco, cuenta bancaria, medio de pago y documento.
- Maestros de clientes, proveedores, bancos, trabajadores, entidades, áreas, centros de costos y subdiarios.
- Control de adopción/migración entre versiones del PCGE y mapeos trazables.
- Pruebas con empresas ficticias **comercial, servicios, industrial, agrícola, ganadera, construcción, extractiva y transporte/logística**, incluyendo mezcla de actividades y separación de perfiles tributarios por empresa.
- Mantener **historial de regímenes tributarios** y perfiles de ingresos/UIT por ejercicio. Normalizar el valor genérico `ESPECIAL` («Otros Regímenes Especiales») hacia regímenes concretos, sin romper registros históricos ni confundirlo con `RER`.

**Entregable:** asistente funcional y empresa apta para iniciar registros.

**Puerta F3:** crear empresa de prueba y registrar su primer asiento, sin modificaciones manuales en SQL.

### FASE 4 — UX/UI contable en Vue (4 semanas; parcialmente paralela)

**Objetivo:** una interfaz profesional, consistente y eficiente para contadores.

**Trabajo:**
- Separar layouts de autenticación y aplicación.
- Selector de empresa persistente en sidebar usando estado global de Vue (p. ej. Pinia) con validación de permisos.
- Mejorar navegación y carga de datos con Vue Router y estrategia de caché/queries apropiada.
- Diseñar **un editor de asiento** con cabecera única y tabla de partidas agregadas; eliminar formularios repetitivos.
- Autocompletado de cuentas/entidades, validación contextual y totales Debe/Haber en tiempo real.
- Listas avanzadas: filtros, paginación, columnas, búsqueda, exportación y estados vacíos/carga/error.
- Biblioteca visual accesible, responsiva, atajos de teclado y confirmación de cambios destructivos.
- Pruebas de navegadores desktop/móvil y de accesibilidad.

**Entregable:** flujo usable de configuración, asiento, consulta y exportación.

**Puerta F4:** completar un asiento desde una sola pantalla, sin cambiar empresa en cada vista ni repetir formularios por línea.

### FASE 5 — Libros, cuentas por cobrar/pagar y operaciones (6 semanas)

**Objetivo:** habilitar el ciclo contable mensual con saldos trazables.

**Trabajo:**
- Libro Diario (incluido formato simplificado donde aplique), Libro Mayor y Balance de Comprobación (movimientos y saldos). Disponibilidad de reportes separada de su obligatoriedad tributaria.
- Auxiliares por entidad/documento; cuentas por cobrar, cuentas por pagar y aplicación de cobros/pagos.
- Caja y bancos, cuentas 104xxx, medios de pago y conciliación bancaria.
- Apertura, ajustes, regularizaciones, cierres y reapertura autorizada.
- Reportes PDF/Excel y vistas imprimibles con filtros y origen verificable.
- Reconciliación del mayor y saldos con el Libro Diario, fuente de verdad.
- Catálogo de **tipos de libros contables** y estados de obligación por empresa/ejercicio; calcular los mínimos desde reglas versionadas SUNAT, no únicamente desde un booleano.
- Evitar saldos editables manualmente desligados del ledger.
- Conciliar mensualmente débito IGV local, crédito fiscal admitido/no admitido, prorrata si corresponde y **SFE aplicado a IGV local**, sin mezclar SFMB, solicitudes de devolución ni caja; referencia: [módulo SFE/SFMB](docs/F6-IGV-SFE-SFMB-EXPORTADORES.md).

**Entregable:** ciclo contable operativo para una empresa ficticia de punta a punta.

**Puerta F5:** movimientos y saldos concilian; cierre impide contabilización no autorizada; reportes reproducibles.

### FASE 6 — SUNAT, PLE, RCE/RVIE y conciliación SIRE (6 semanas)

**Objetivo:** preparar información y archivos tributarios según formatos y obligación aplicables.

**Trabajo:**
- Versionar tablas SUNAT de **libros electrónicos** por formato, código y vigencia; no confundir con catálogos de emisión electrónica.
- **Avance parcial de referencias:** catálogo SEE/INEI y tablas PLE Anexo 3 publicadas como consulta global, con edición y fuente por separado; Tablas 27, 28 y 30 migradas y 50 pruebas (618 aserciones) aprobadas en DEV el 25/10/2026 según salida del usuario. Continuar conciliación de tablas pendientes y actualizaciones normativas; los catálogos históricos no autorizan uso actual de un código. [Inventario](backend/database/reference_data/README-SEE.md).
- Determinar libros obligatorios según **régimen tributario, ingresos anuales brutos/netos según norma, tramo UIT del ejercicio (300/500/1700), fecha de vigencia y actividad**, cubriendo NRUS, RER, RMT y General, así como contabilidad completa y registros adicionales.
- Diferenciar el libro obligatorio del **medio de llevado** (PLE, SIRE, físico/electrónico); gestionar fecha de inicio de obligatoriedad, rectificaciones, cambios de régimen y sustento legal por empresa. No depender de `is_sire_obliged`/`is_ple_obliged` manuales como único dato.
- Registro de Compras y Registro de Ventas con comprobantes, serie, número, fechas, RUC, IGV y moneda.
- Generación/validación de archivos PLE y de libros sujetos a obligación.
- Flujos de importación, comparación y conciliación para RCE/RVIE y SIRE, conforme a interfaces oficiales disponibles.
- Reglas de duplicados, observaciones, rectificaciones, periodos y control documentario.
- Pruebas con casos peruanos (gravado, exonerado, inafecto, notas, diferencias).
- Incorporar **SFE y SFMB de exportadores de bienes/servicios**, incluyendo empresas mixtas con ventas nacionales, límite por exportaciones computables (FOB/DAM, facturas de servicios, notas), arrastre, PDB Exportadores, compensación y devolución, con pruebas por periodo y rastreo SUNAT. La exportación calificada es **inafecta** al IGV, no gravada con tasa cero. [Especificación normativa](docs/F6-IGV-SFE-SFMB-EXPORTADORES.md).
- Separar crédito fiscal arrastrable de empresas locales, SFE, SFMB determinado, límite disponible, compensaciones, solicitudes pendientes y cobro real; no reconocer dinero en bancos por el cálculo ni crear solicitudes automáticas sin constancia oficial.
- Validación de formato contra especificaciones SUNAT vigentes y muestras aceptadas.

**Entregable:** registros y exportaciones validadas, conciliadas con asientos y documentos.

**Puerta F6:** archivos conformes al formato oficial aplicable, trazables y reproducibles; diferencias justificadas.

### FASE 7 — Estados financieros, NIIF, financiamiento y activos fijos (9 semanas orientativas; alcance ampliado)

**Documento normativo-funcional vinculante para esta fase:** [Plan integral F7 — NIIF 18, NIIF para PYMES, NPIF, NIIF 9 y activos fijos con tratamiento tributario peruano](docs/F7-PLAN-INTEGRAL-NIIF-NPIF-PRESTAMOS-ACTIVOS-FIJOS.md). **Estado: PLANIFICADO, no implementado.** El alcance adicional requiere reestimar la duración antes de iniciar F7.

**Objetivo:** producir EEFF consistentes, registrar préstamos y activos a lo largo de su ciclo completo, y conciliar tratamiento contable-financiero versus tributario peruano.

**Bloque A — Marcos contables y presentación:** determinar por empresa/ejercicio si corresponde NIIF completas, NIIF para las PYMES (ediciones 2015/2025) o NPIF peruana, con sustento de ingresos/UIT y resoluciones del CNC. Preparar NIIF 18 para periodos aplicables (vigencia internacional 2027), cinco categorías de resultados y subtotales, excepciones por actividad principal, comparativos, medidas gerenciales y notas; sin imponer NIIF 18 sobre NIIF PYMES/NPIF. NIIF 19 solo para subsidiarias elegibles.

**Bloque B — Préstamos e instrumentos:** NIIF 9 (o sección equivalente según marco): principal contractual, comisión de desembolso, flujo neto, costo amortizado y tasa de interés efectiva/TIR, periodos de gracia, interés compuesto, cronograma contractual versus contable, pagos, renegociaciones, asientos PCGE, NIC 21, revelaciones y tratamiento tributario de gastos financieros.

**Bloque C — Módulo integral de activos fijos y obra en curso:** expediente documental SUNAT (tipo, serie y correlativo), ficha y componentes, contratos, presupuestos, compras, materiales, mano de obra, valorizaciones, avances y puesta en uso; depreciación financiera NIC 16 y tributaria SUNAT separadas; mejoras vs mantenimiento, cambios de vida/residual, revaluaciones, deterioros, bajas, ventas, leasing, propiedad de inversión e intangibles cuando corresponda; NIC 23, 36, 37, 40, 38, NIIF 16, 5, 13, etc., según el hecho económico.

**Bloque D — Fiscalidad y reporte:** bases contables/fiscales por activo, diferencias temporarias e impuesto diferido NIC 12, IGV, deducibilidad, tasas y límites versionados, Registro de Activos Fijos SUNAT (formatos aplicables, incluido 7.1), trazabilidad CUO, asientos y conciliación a libros/EEFF.

**Implementación incremental F7.0–F7.6:** marcos normativos -> activos básicos -> construcciones -> operaciones posteriores -> impuesto diferido y registro SUNAT -> préstamos NIIF 9 -> EEFF NIIF 18 y versiones PYME/NPIF. Las subtareas, normas aplicables, estructuras conceptuales, pruebas y fuentes oficiales constan en el [anexo F7](docs/F7-PLAN-INTEGRAL-NIIF-NPIF-PRESTAMOS-ACTIVOS-FIJOS.md).

**Entregable:** EEFF conciliados, cronogramas de crédito, auxiliares de activo contable/fiscal, impuesto diferido y reportes SUNAT trazables.

**Puerta F7:** EEFF = libros; préstamo = flujos y TIE reproducibles; activos = costos y depreciación financiera/fiscal auditables; obra en curso sin depreciación financiera antes de disponibilidad; NIC 12 y Registro de Activos Fijos conciliados; pruebas multiempresa A/B aprobadas.

### FASE 8 — QA integral, rendimiento, preview y preparación productiva (4 semanas)

**Objetivo:** liberar una versión candidata estable y respaldada por evidencia.

**Trabajo:**
- Ejecutar suites unitarias, integración, end-to-end, seguridad, aislamiento tenant, concurrencia y recuperación.
- Revisar índices, planes de ejecución, carga, límites, logs y alertas.
- Ejecución **manual** de pruebas, lint, typecheck y build antes de publicar; no se utilizan GitHub Actions.
- Ensayar reconstrucción por migraciones, rollback controlado y restauración de respaldos.
- Publicar un preview, verificar operación con usuarios de prueba y aprobar manuales.
- Definir checklist de paso a producción, responsables, soporte inicial y criterios de rollback.

**Entregable:** release candidate verificada, documentación y acta de aceptación.

**Puerta F8:** cero vulnerabilidades críticas conocidas, integridad contable probada, backups restaurables, pruebas obligatorias aprobadas y decisión explícita de despliegue.

---

## 5. Arquitectura objetivo y límites

- **API:** Laravel; controladores delgados, FormRequest/DTO, servicios de dominio e interfaces bien definidas.
- **Frontend:** Vue 3 + TypeScript + Tailwind; módulos funcionales, composables, estado tenant global, formularios y tablas accesibles.
- **BD:** Supabase/PostgreSQL como servidor; **DDL exclusivamente mediante migraciones de Laravel** con conexión `pgsql_migrations`, sin cambios de esquema desde el editor SQL de Supabase. Transacciones, `NUMERIC`, claves foráneas compuestas, triggers contables y RLS según corresponda.
- **Seguridad:** Sanctum, autorización por empresa/rol, privilegios mínimos, secretos fuera del cliente y auditoría.
- **Contabilidad:** ledger inmutable para POST, borradores separados cuando aplique, correlativos concurrentes, idempotencia y ajustes con trazabilidad.
- **Normativa:** catálogos vigentes con versión, fuentes y fecha de aplicación; EEFF y libros por reglas verificables.
- **Entrega:** un único repositorio, migraciones reproducibles, pruebas, documentación y previews controladas.

### Reglas de cambio

Un cambio que afecte asientos, saldos, períodos, RLS o usuarios requiere: (1) caso de uso y riesgo, (2) prueba previa, (3) migración o código versionado, (4) validación multiempresa y (5) evidencia de salida. No ejecutar cambios irreversibles directamente en Supabase sin aprobación y mecanismo de recuperación.

---

## 6. Riesgos iniciales y tratamiento

| ID | Riesgo | Gravedad | Tratamiento / fase |
|---|---|---|---|
| R01 | Tablas `public` sin RLS con grants públicos (incluidos tokens) | **Crítica** | F0: inventario; F1: `REVOKE` y políticas específicas, pruebas directas API |
| R02 | Contexto tenant persistente por sesión en conexiones reutilizadas | **Crítica** | F1: transacciones, limpieza garantizada y pruebas de pooling |
| R03 | Uso de `float` para importes y tasas | **Alta** | F2: decimal exacto y casos de redondeo |
| R04 | Correlativo `COUNT + 1` bajo concurrencia | **Alta** | F2: asignación serializada/única y reintentos idempotentes |
| R05 | Documentación normativa potencialmente desactualizada | **Alta** | F0/F6/F7: fuentes oficiales, versionado y vigencias |
| R06 | Funciones SQL con `search_path` mutable | Alta | F1: función por función y privilegios |
| R07 | Índices insuficientes o innecesarios | Media | F8: medir antes de agregar/eliminar |
| R08 | Cobertura de pruebas limitada o no verificada | Alta | F0 baseline; controles continuos F1–F8 |
| R09 | Acoplamiento de módulos / regresiones UX | Media | F3/F4: contratos, tests y diseño modular |
| **R10** | **Contraseña de BD versionada en `backend/phpunit.xml`** | **Crítica** | F0: registrar exposición; rotación urgente y retiro del secreto, incluidos rastros de Git, antes de ejecutar pruebas |
| R11 | Tests usan la base única de desarrollo | Alta | F0: revisar cada test, forzar entorno de pruebas y rollback, confirmar conexión y respaldos antes de ejecutarlos; no crear otra BD |
| R12 | README cita erróneamente resolución del PCGE 2026 | Media | F0: corregido en README; norma oficial **002-2026-EF/30**, PCGE 2026 obligatorio desde **2028**, adopción anticipada posible |
| R13 | GitHub Actions descartado; verificación manual vigente | Baja | F8: workflows eliminados, run [39354337434](https://github.com/jwichpas/contabilidad/actions/runs/39354337434) sin runner ni pasos; ejecución manual hasta resolver disponibilidad |
| R15 | Rol `app_backend` con contraseña predeterminada posible en instalación nueva | Alta | F0: revisar migración original y secretos; F1: evitar valores de contraseña por defecto y rotar credenciales expuestas mediante flujo seguro |

**Política de manejo:** un riesgo crítico abierto puede bloquear la habilitación de usuarios reales o el despliegue, incluso si el módulo parece funcional.

---

## 7. Método de implementación, gobernanza y evidencias

**Estados permitidos por fase y actividad:** `NO INICIADA` → `EN PROGRESO` → `EN VALIDACIÓN` → `COMPLETADA`; adicional `BLOQUEADA` si existe impedimento.

**Definición de terminado (DoD) de una tarea:**
- Código y/o migración versionados en `main`, cuando corresponda.
- Prueba automatizada o protocolo manual con resultado registrado.
- Verificación de seguridad, precisión, empresa/tenant y normativa según el cambio.
- Sin regresiones críticas conocidas; documentación actualizada.
- Evidencia enlazada (commit, salida de ejecución manual, captura, consulta de prueba o reporte) y responsable/revisor indicado.

**Reglas de seguimiento:**
1. Actualizar casillas y estado solo **después de la evidencia**, nunca por expectativa.
2. Registrar fecha, responsable, commit y resultado del gate de fase.
3. Conservar los hallazgos no resueltos en la tabla de riesgos.
4. Replanificar duración y dependencias si la F0 descubre trabajo no previsto.
5. Mantener el plan en este archivo y enlazar decisiones relevantes a issues/commits, sin crear ramas adicionales automáticamente.
6. No desplegar por cada ajuste menor: agrupar validaciones y publicar previews deliberados.

**Plantilla para registro de avance:**

```md
### Actualización YYYY-MM-DD — Fase X
- Responsable / revisor:
- Estado: NO INICIADA | EN PROGRESO | EN VALIDACIÓN | COMPLETADA | BLOQUEADA
- Actividades cerradas y evidencia (URL de commit/evidencia manual):
- Pruebas realizadas / resultados:
- Riesgos nuevos o mitigados:
- Bloqueos y decisiones:
- Próximo paso:
- Gate de salida aprobado por:
```

---

## 8. Hitos y puertas de calidad

| Hito | Alcance | Estado vigente (22/10/2026) | Condición verificable |
|---|---|---|---|
| **H1 — Base segura** | F0–F2 | ⏳ Pendiente: F1 validada, respaldo/restauración y F2.2/F2.3 restantes | Inventario, RLS/grants corregidos, aislamiento y contabilización exacta/concurrente probados |
| **H2 — Sistema operativo** | F3–F5 (núcleo) | ⏳ Pendiente: F3.2 aprobada, resto en desarrollo | Alta empresa + plan + asiento + Diario/Mayor/Balance + cierre sin operaciones manuales |
| **H3 — Cumplimiento tributario** | F5–F6 | ⬜ Pendiente | Libros y reportes electrónicos validados y conciliados |
| **H4 — Versión candidata** | F7–F8 | ⬜ Pendiente | EEFF/NIIF/AF comprometidos, tests integrales, preview y aceptación formal |

**Condición de desbloqueo:** cada hito requiere evidencias enlazadas y visto bueno explícito. El cronograma no reemplaza las puertas de calidad.

### Registro de aprobación (completar cuando suceda)

| Hito / Fase | Fecha de aprobación | Responsable | Evidencia | Estado |
|---|---|---|---|---|
| F0 | — | — | [Diagnóstico en progreso](docs/FASE-0-DIAGNOSTICO.md) | EN PROGRESO; pendiente de aprobación |
| F1 | 2026-10-22 (técnica) | Pruebas manuales | [F2.3 HTTP/RLS](docs/F2-3B-MOTOR-ANALITICO-POST.md) y [registro](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md) | 3/3 actividades verificadas en DEV; aprobación formal H1 pendiente |
| F2 | — | — | [F2.3b–h probadas](docs/F2-3B-MOTOR-ANALITICO-POST.md), [decimal](backend/app/Support/Math/Decimal.php) | 3/3 completas; F2.3 aprobada con HTTP Neon, doble sesión Docker y apertura auditada desde Vue |
| F3 | — | — | [Preflight matriz](backend/scripts/phase2-neon-analytic-promotion-preflight.php) | 1/3 completa; asistente y demás maestros pendientes |
| F4 | — | — | [Editor único](frontend/src/modules/accounting/views/JournalEntryView.vue) | En implementación; sin aprobación integral de UX |
| F5 | — | — | — | NO INICIADA |
| F6 | — | — | — | NO INICIADA |
| F7 | — | — | — | NO INICIADA |
| F8 | — | — | — | NO INICIADA |
| H1–H4 | — | — | — | PENDIENTES |

---

## 9. Orden de ejecución vigente (actualizado 25/10/2026)

**Se prioriza trabajo funcional y validación manual.** El motor contable cuenta con pruebas manuales PASS de HTTP 201/422/403, monedas PEN/USD, contabilización analítica 94/95/79, extornos, trazabilidad, RLS y aislamiento por empresa. F2.3b–h y el HTTP de cierre/apertura/reapertura/bloqueo sustentan la aprobación de la actividad F2.3 en DEV; el cierre global del proyecto sigue sujeto a F8.

1. **F3.1:** alta HTTP real de empresa 4 y configuración fiscal/PCGE aprobadas funcionalmente; Vue 18/18 unitarias, typecheck y build PASS. **Último POST reversible: 17,43 s / 52 SQL, objetivo de rendimiento alcanzado en ese ensayo.** El sector almacenado fue corregido a TRANSPORTE_LOGISTICA para CIIU 4923 mediante HTTP PUT, con COMMIT y auditoría ID 83; verificado por lectura independiente en Neon DEV. **F3.1 aprobada**, no repetir el alta. [Evidencia](docs/F3-1-ACEPTACION-ALTA-REAL-NEON.md).
2. **F3.1 sector corregido y auditado** (ID 83); no repetir el comando de aplicación. **F3.4/F3.5** ya han pasado sus pruebas; el asiento ID 52 quedó persistido en empresa 4. Continuar la corrección del CIIU, **F3.3 maestros** y **F4.2** con el editor único de asientos. Conservar los datos de la empresa ID 4 y los datos DEMO, sin reejecutar F3.4/F3.5.
3. Completar F4 y F5: editor único, historial con partidas automáticas, Diario/Mayor/Balance, CxC/CxP y cierre.
4. **F6 catálogos:** migraciones PLE `200000`–`220000` y pruebas de consulta aprobadas en DEV. Cotejar visualmente las etiquetas extraídas de 34 y verificar en fuentes oficiales la edición y aplicabilidad normativa por tabla antes de validar operaciones. Mantener el aislamiento frente a SEE/SIRE. Después, integrar reglas operativas y generación/validación PLE con pruebas de punta a punta. F7 (NIIF/NPIF/activos/préstamos) sigue planificada por módulos verificables.
5. Aplicar **pruebas manuales de regresión** con [el procedimiento aprobado](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md) antes de aceptación F8; **sin GitHub Actions**.

**Regla de avance:** modificar la casilla, la evidencia, el conteo y el estado de fase/hito en una misma edición del README. Ningún `--plan` ni resultado de sintaxis se considera por sí solo evidencia funcional.

---

## 10. Checklist de seguimiento

> **Estado reconciliado al 25/10/2026: 8/32 actividades aprobadas (25%).** El total incluye todas las casillas F0.1–F8.3, incluidas F6.4 y F7.0–F7.6. El antiguo indicador **0/27** era incorrecto: existían **32 casillas**, no 27. Cada `[x]` cuenta únicamente con evidencias del alcance completo; `[ ]` puede tener subpruebas PASS sin representar una aprobación global.

### Fase 0 — Diagnóstico y línea base
- [ ] **F0.1** Inventariar Supabase, grants/RLS y respaldo con restauración verificada. *Pendiente certificar restauración recuperable y custodia del backup.*
- [ ] **F0.2** Contrastar migraciones, código, módulos y estado funcional real. *Inventario realizado parcialmente; actualizar matriz funcional tras migración a Neon.*
- [ ] **F0.3** Ejecutar baseline de pruebas y revisar documentación normativa. *Pruebas puntuales realizadas; baseline completo y aceptación normativa pendientes.*

### Fase 1 — Seguridad
- [x] **F1.1** Corregir exposición pública, privilegios y políticas RLS sin bloquear backend. [Evidencia de privilegios/roles y RLS](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md). *Aprobada en Neon DEV; sin inferir seguridad de una producción no desplegada.*
- [x] **F1.2** Corregir contexto tenant transaccional, pooling y funciones privilegiadas. [Pruebas tenant/RLS bajo app_backend](docs/F2-3B-MOTOR-ANALITICO-POST.md). *Contexto por transacción y conexión directa usados en ensayos aprobados.*
- [x] **F1.3** Probar separación entre empresas, roles y permisos. [HTTP 403 y RLS ACTIVE simultáneo en Docker PG18](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md). *A/B aisladas; auditor sin membresía/permiso.*

### Fase 2 — Motor contable
- [x] **F2.1** Eliminar punto flotante del circuito monetario y validar precisión. [Decimal PHP](backend/app/Support/Math/Decimal.php), [pruebas manuales PEN/USD y partida doble exacta](docs/F2-3B-MOTOR-ANALITICO-POST.md). *Importes DECIMAL 4 y TC 6; cálculos frontend con BigInt.*
- [x] **F2.2** Implementar numeración segura, idempotencia y atomicidad. **APROBADO:** Docker PostgreSQL 18 con 20 migraciones, concurrencia entre conexiones app_backend, HTTP 201/200/409, clave y recibo inmutables FORCE RLS; migración 22 en Neon DEV, HTTP real Sanctum/app_backend (1 recibo, 1 asiento, 1 auditoría), extorno y rechazo de duplicados, más ROLLBACK con cero movimientos/recibos persistidos. Vue: 16/16 tests, typecheck y build PASS. [Evidencia](docs/F2-2-IDEMPOTENCIA-POST.md).
- [x] **F2.3** Validar POST, extornos, cierre y controles de partida doble. **APROBADO:** POST/extorno idempotente y RLS por empresa; HTTP real Neon OPEN→CLOSED→OPEN→CLOSED→LOCKED (403 roles, 409 transiciones, 422 POST/extorno bloqueados y auditorías) con rollback; carreras CLOSE-first y POST-first con dos conexiones PostgreSQL 18 en Docker, NOWAIT 55P03 y asientos balanceados; Vue compila y muestra estado y acciones. **E2E real:** apertura de enero 2026 para DEMO A desde la interfaz, verificada por lectura directa en Neon (OPEN, 0 asientos, 1 auditoría). **RLS app_backend:** DEMO B ve 0, DEMO A ve 1. [Evidencias](docs/F2-3-CIERRE-PERIODOS.md).

### Fase 3 — Empresas y maestros
- [x] **F3.1** Asistente de creación y configuración fiscal de empresas. **APROBADO en Neon DEV:** wizard Vue → HTTP 201 empresa ID 4, ADMIN, PEN/USD, EIRL/RMT, tipo SUNAT 07, CIIU 4923, tributos 1011/3031, PCGE 2.966 cuentas (1.214 operativas), 6 áreas, 9 flujos NIC 7 y auditoría. SUNAT RUC/reglas de alta: 6 pruebas / 537 aserciones; Vue 18/18, typecheck y build PASS. Ensayo HTTP reversible: **17,43 s / 52 SQL**. **Sector COMERCIAL → TRANSPORTE_LOGISTICA corregido con PUT HTTP 200 y COMMIT, auditoría ID 83**; verificación SELECT independiente en Neon confirmó sector, transición auditada, fiscalidad, PCGE y asiento ID 52 preservado. No volver a ejecutar `--apply=contabilidad-dev`. [Evidencia F3.1](docs/F3-1-ACEPTACION-ALTA-REAL-NEON.md).
- [x] **F3.2** Consolidar plantillas PCGE y cuentas operativas parametrizadas. *Neon DEV: 3.401 plantillas (PCGE 2019/2026), 2.966 cuentas y 1.214 operativas de seis dígitos por empresa; [verificaciones](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md).*
- [ ] **F3.3** Completar maestros, dimensiones y empresas ficticias. **Áreas en partidas: Unit 2/2 (5 aserciones) y Feature 5/5 (44 aserciones, Exit Code 0) PASS el 24/10/2026**, según ejecución del usuario; faltan aceptación visual, FK/concurrencia y escenarios integrales. [Evidencia](docs/F3-3-AREAS-EN-PARTIDAS.md). **Incremento de anexos backend VALIDADO:** `CompanyEntityMasterCrudTest` **4/4 (51 aserciones)**, `CompanySetupAndCatalogsTest` **6/6 (44)**, filtro Feature/Tenant **20/20 (92)**. La API `entities` soporta lectura, alta, edición, desactivación, auditoría e identidad SUNAT bajo RLS. En Neon DEV se cargaron [7 anexos por empresa DEMO y 7 eventos auditados por empresa](docs/F3-3-ANEXOS-DEMO-NEON.md), sin datos de personas reales. **Vista Vue F3.3 compilada en `#anexos`**, con CRUD, filtros, paginación y permisos desde el estado global de empresa; **`vue-tsc --noEmit` PASS, 21/21 tests unitarios PASS y `vue-tsc -b && vite build` PASS (Vite 6.4.4, 1.619 módulos; build 17,50 s)** según ejecución manual del 23/10/2026. Pendientes: prueba funcional con sesión real, dimensiones y escenarios multisectoriales. **Historial fiscal: migración ya aplicada en Neon DEV según evidencia manual del usuario; CompanyFiscalProfileTest 4/4 PASS (36 aserciones). Vue `#historial-fiscal` publicado: 24/24 tests y build con vue-tsc -b PASS (1.621 módulos, 6,80 s); aceptación funcional con sesión real pendiente**; conservar la actividad pendiente hasta la aceptación integral. [Evidencia y pasos](docs/F3-3-MAESTROS-DIAGNOSTICO-NEON.md).

### Subhitos técnicos de Fase 3 (no agregan casillas al total 32)

> Las casillas F3.1–F3.3 son **actividades del Plan Maestro**. Los nombres F3.4 y F3.5 son **hitos de pruebas técnicas** que antes solo aparecían fuera de este checklist. Igualmente, la prueba de seguridad llamada F3.2 no sustituye a la actividad F3.2 de PCGE, ni el ensayo F3.3 sustituye al cierre de maestros.

| Hito técnico | Validación al 23/10/2026 | Evidencia y alcance |
|---|---|---|
| F3.1 · Onboarding HTTP | **PASS y cierre actividad F3.1** | HTTP 201 real de ID 4; 17,43 s / 52 SQL; corrección COMERCIAL → TRANSPORTE_LOGISTICA mediante PUT 200 y auditoría ID 83, confirmada por SELECT Neon DEV |
| F3.2 · Aislamiento TenantContext | **PASS** | PHPUnit Feature filtro Tenant: **19/19 tests, 78 aserciones**, RLS, roles, FK compuesta, savepoints |
| F3.3 · Verificación empresa persistente | **PASS** | phase3-neon-persistent-company-verify.php: **2.966 cuentas / 1.214 operativas**, auditoría y aislamiento; se ejecutó antes de persistir el asiento |
| **F3.4 · Primer asiento HTTP reversible** | **PASS** | phase3-neon-first-journal-http.php: período 201, POST 201, idempotencia 200/409, constraints, auditoría y **ROLLBACK sin escrituras persistidas**. No repetir sobre empresa 4 tras F3.5 |
| **F3.5 · Primer asiento HTTP persistente** | **PASS / COMMIT** | phase3-neon-first-journal-persist.php: **asiento ID 52, empresa 4**, un período octubre 2026, un FX, un recibo, dos auditorías; HTTP 201/200/409, POST-COMMIT PASS. No reejecutar |

**Puerta F3 global aún abierta:** el primer asiento está persistido y comprobado; la reconciliación sector/CIIU fue confirmada; faltan maestros F3.3 y escenarios sectoriales integrales. Estos PASS no elevan por sí solos la cuenta de actividades completas.

### Fase 4 — Interfaz
- [ ] **F4.1** Separar layouts, navegación y selector global de empresa. *Implementación avanzada; revisar UX y flujos de navegación integrados.*
- [ ] **F4.2** Sustituir formularios repetidos por editor único de asientos. *Editor único presente en Vue; se limpia el borrador al cambiar empresa y se descartan respuestas tardías del tenant anterior. Se bloquean ediciones durante POST y se reconcilia el redondeo bimoneda sin alterar moneda base. Un formulario para la partida seleccionada y tabla/lista de partidas agregadas, sin controles repetidos por partida; avisos de campos faltantes y buscador de cuentas legible en móvil; build y 53 pruebas frontend PASS localmente. POST `10-00002` verificado en Neon DEV con cuatro cuentas distintas, anexo persistido y PEN/USD cuadrados; selector de terceros opaco en móvil y skeletons/spinners al cargar sesión, editor, historial y anexos; [evidencia](docs/F4-2-CAMBIO-DE-EMPRESA-EDITOR.md). `10-00003` quedó en DEMO A antes de mostrarse B. La selección ahora cambia inmediatamente en el frontend, bloquea escrituras hasta confirmación y revierte ante rechazo; test diferido y 54 pruebas frontend PASS. Captura móvil confirma la espera visible al cambiar a B mientras se envía un asiento; `10-00004` quedó en DEMO A. Transición con aviso y skeletons; respuestas de la vista anterior invalidadas. La suite de autorización y auditoría del cambio pasó 11/11 (33 aserciones) en el entorno del usuario; el switch medido bajó de 4345,9 a 3286,0 ms entre dos muestras, sin certificar una línea base. Capturas de escritorio y POST 201 corroborados con lectura Neon DEV: el asiento `10-00006` (ID 114) se asentó en DEMO A con cuentas 421200/601100, anexo y PEN/USD cuadrados mientras la interfaz solicitaba B; no se encontró asiento en B. La captura de B solo acredita la espera, sin mostrar la finalización del cambio. El POST de prueba siguiente registró `10-00007` (ID 115) en DEMO A con dos cuentas y PEN/USD cuadrados; `request_total=13476,0 ms`, de ellos `journal_preflight=5277,0 ms`, `journal_write=3219,9 ms` y `journal_response=1248,8 ms`. Se agruparon cuatro comprobaciones de esquema en una consulta y se evitó recargar las líneas ya obtenidas; rendimiento posterior y pruebas PHP aún pendientes. La captura posterior muestra USD 279.0000 por lado a TC 3.758000 con PEN 1048.4820 calculado; `JournalEntryTest` pasó 7/7 (8549 aserciones), incluido POST de prueba USD y persistencia exacta. Restan comprobar POST USD desde la pantalla, redondeo de 0,0001, aceptación móvil/accesibilidad y finalización visual A→B.*
- [ ] **F4.3** Mejorar tablas, validaciones, accesibilidad y responsive.

### Fase 5 — Gestión contable
- [ ] **F5.1** Consolidar Diario, Mayor y Balance de Comprobación.
- [ ] **F5.2** Completar CxC, CxP, bancos y conciliación.
- [ ] **F5.3** Validar cierres, reconciliación y reportes PDF/Excel.

### Fase 6 — SUNAT
- [ ] **F6.1** Versionar catálogos SUNAT y generar archivos PLE aplicables. *Consulta global de solo lectura para SEE/INEI y otras tablas SUNAT, con espacios de códigos y ediciones independientes para PLE, SEE y SIRE. El usuario confirmó las migraciones PLE hasta `220000` DONE y las pruebas de fuentes/API **60/60 PASS (705 aserciones)** el 25/10/2026. Las tablas PLE del inventario Anexo 3 están instaladas, incluida la 34 por sector con posiciones repetidas. Faltan cotejo individual de etiquetas extraídas de 34, comprobación de vigencia y aplicabilidad por edición, validaciones operativas, generación/validación de archivos PLE y aceptación integral. Los PASS de catálogos no cierran F6.1.* [Inventario y procedencia](backend/database/reference_data/README-SEE.md).
- [ ] **F6.2** Incorporar registros RCE/RVIE y flujos de conciliación SIRE.
- [ ] **F6.3** Validar formatos, duplicidades, observaciones y conciliación.
- [ ] **F6.4** Implementar y probar SFE/SFMB (exportaciones bienes/servicios y empresas mixtas): origen del crédito, aplicación a IGV local, límites/arrastres, PDB, compensación/devolución y trazabilidad. [Documento de diseño](docs/F6-IGV-SFE-SFMB-EXPORTADORES.md).

**Secuencia de referencias F6.1 (sin crear casillas adicionales):**

- [x] Separar los espacios de claves SEE, PLE Anexo 3, SIRE y Tabla 8; exponer consulta global versionada y de solo lectura en la API y el frontend.
- [x] Registrar y probar en DEV las ediciones históricas PLE 27, 28 y 30: migraciones `150000`, `160000` y `170000` DONE; 50 pruebas PHP PASS, 618 aserciones, según salida del usuario del 25/10/2026.
- [x] Aplicar la migración `2026_10_25_180000_add_ple_table_32_nonresident_service.php` y ejecutar pruebas Laravel de fuentes/API; DONE, 52/52 PASS (632 aserciones) y verificador del plan PASS según salida del usuario.
- [x] Aplicar la migración `2026_10_25_190000_add_ple_table_33_historical_exemptions.php` y ejecutar pruebas Laravel de fuentes/API; DONE y 54/54 PASS (646 aserciones) según salida del usuario.
- [x] Instalar las referencias PLE 31, 34 y 35: migraciones `200000`, `210000`, `220000` DONE y 60/60 pruebas PHP PASS (705 aserciones) según salida del usuario.
- [ ] Cotejar las etiquetas de Tabla 34 y las modificaciones posteriores por tabla; registrar vigencia y aplicabilidad comprobada por edición antes de usar códigos en operaciones.
- [ ] Incorporar reglas de uso de códigos en libros y archivos PLE por empresa/periodo, con pruebas de formatos y trazabilidad histórica; completar aceptación funcional F6.1.

### Fase 7 — NIIF, NPIF, préstamos y activos fijos

> Las **siete** actividades F7.0–F7.6 **sí forman parte** del denominador vigente de 32 actividades. [Especificación](docs/F7-PLAN-INTEGRAL-NIIF-NPIF-PRESTAMOS-ACTIVOS-FIJOS.md).

- [ ] **F7.0** Motor de selección de marco: NIIF completas / NIIF PYMES 2015-2025 / NPIF, por empresa, ejercicio y norma peruana aplicable.
- [ ] **F7.1** Activos fijos: altas, expedientes SUNAT, componentes, depreciación financiera NIC 16 y tributaria independiente.
- [ ] **F7.2** Construcciones en curso: contratos, costos, mano de obra, NIC 23 cuando corresponda y puesta en uso.
- [ ] **F7.3** Mejoras, cambios de estimaciones, bajas, ventas, deterioro, revaluación, arrendamiento y normas conexas.
- [ ] **F7.4** NIC 12 y fiscalidad peruana: diferencias temporarias, impuesto diferido, Registro de Activos Fijos y conciliaciones.
- [ ] **F7.5** Préstamos NIIF 9: costo amortizado, TIR/TIE, comisión, gracia, cronograma, devengos y asientos.
- [ ] **F7.6** EEFF NIIF 18 con categorías y subtotales, revelaciones y reportes alternativos NIIF PYMES/NPIF.

### Fase 8 — Liberación
- [ ] **F8.1** Completar pruebas y optimización de rendimiento/seguridad.
- [ ] **F8.2** Ejecutar verificación **manual** de pruebas, compilación, migraciones y recuperación; **sin GitHub Actions**. [Procedimiento](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md).
- [ ] **F8.3** Validar preview, documentación y aceptación final.

### Resumen vigente de seguimiento

| Indicador | Estado real (25/10/2026) | Evidencia / siguiente control |
|---|---|---|
| Actividades aprobadas | **8/32 (25%)** | Contar únicamente `[x]` de esta sección |
| Actividades pendientes | **24/32 (75%)** | Incluyen subtareas parcialmente desarrolladas |
| Fase de seguridad F1 | **3/3 con validación técnica en DEV** | Pendiente aprobación formal del hito H1 |
| Fase del motor F2 | **3/3 completas**; **F2.3 aprobado** | HTTP, concurrencia Docker, RLS y apertura real con auditoría verificados |
| Fase de empresas F3 | **2/3 completas** | F3.1 alta/corrección sector aprobada con auditoría 83 y comprobación Neon; F3.2 PCGE aprobada; F3.3 maestros pendiente; F3.4/F3.5 técnicos PASS |
| Fase SUNAT F6 | **0/4 actividades completas; F6.1 en progreso** | Migraciones PLE hasta Tabla 35 DONE y 60/60 pruebas de referencias PASS (705 aserciones), reportadas el 25/10/2026; falta vigencia, integración operativa y archivos PLE |
| Fases formalmente aprobadas | **0/9** | Hitos y aceptación explícita de sección 8 |
| Hitos aprobados | **0/4** | H1–H4 requieren puertas completas |
| Base de desarrollo | **Neon PG18**; migraciones PLE hasta `220000` aplicadas; 4 empresas; 9 membresías; 3 DRAFT; 0 ACTIVE; enero DEMO A OPEN, octubre empresa 4 OPEN, **asiento 52 persistido** | Evidencia F3.5 POST-COMMIT del 23/10/2026 |
| Modalidad de pruebas | **Manual exclusivamente** | [Guía y evidencias](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md) |
| Próximo trabajo funcional | **F3.3 aceptación integral y F4.2 editor único; F6.1 aplicabilidad y archivos PLE** | [Maestros F3.3](docs/F3-3-MAESTROS-DIAGNOSTICO-NEON.md) y [ediciones SUNAT](backend/database/reference_data/README-SEE.md); ninguna de estas actividades se declara cerrada |

### Evidencias que justifican las ocho actividades aprobadas

| Actividad | Validación |
|---|---|
| F1.1 | ACL/rol de aplicación, RLS y aislamiento: [ensayos manuales](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md) |
| F1.2 | Aislamiento transaccional tenant, conexión de roles y FORCE RLS: [F2.3c/d/h](docs/F2-3B-MOTOR-ANALITICO-POST.md) |
| F1.3 | HTTP 403 y consultas multiempresa protegidas: [F2.3d/h](docs/F2-3B-MOTOR-ANALITICO-POST.md) |
| F2.1 | Matemática exacta bimoneda mediante Decimal/BigInt y triggers: [F2.3b/h](docs/F2-3B-MOTOR-ANALITICO-POST.md) |
| F2.2 | Numeración segura, idempotencia HTTP 201/200/409: [F2.2](docs/F2-2-IDEMPOTENCIA-POST.md) |
| F2.3 | POST, extornos, períodos y bloqueos con pruebas de concurrencia: [F2.3](docs/F2-3-CIERRE-PERIODOS.md) |
| F3.1 | Wizard HTTP 201, SUNAT 51/417/38, PHP/Vue y PCGE; PUT sector CIIU 4923 con auditoría 83 y verificación independiente Neon DEV: [aceptación F3.1](docs/F3-1-ACEPTACION-ALTA-REAL-NEON.md) |
| F3.2 | PCGE global 3.401; por compañía 2.966, de ellas 1.214 operativas; 3 matrices de 454 rutas: [preflight F2.3f](docs/VALIDACION-MANUAL-Y-EVIDENCIAS.md) |

**Control local del checklist (sin conexión a BD):** ejecutar `php scripts/verify-plan-master-checklist.php --check` desde `backend/` después de modificar el Plan Maestro. Revisa 32 casillas únicas, totales, resumen F3, evidencias y referencias a F3.4/F3.5. **No modifica casillas ni decide aprobaciones automáticamente.**

**Política documental:** actualizar la casilla, evidencia, conteos y estado en **una sola edición**. Los ensayos F3.4/F3.5 figuran en una tabla de subhitos pero no se suman a las 32 casillas. Los avances cronológicos antiguos están en [el archivo histórico](docs/HISTORIAL-PLAN-MAESTRO-2026-10.md) y no indican el estado actual.

---

## 11. Referencias y control documental

- Código y arquitectura actual: `backend/`, `frontend/`, `backend/database/migrations/`, `backend/tests/`, `README.md`.
- **Política obligatoria de esquema Laravel:** [docs/ARQUITECTURA-BD-LARAVEL.md](docs/ARQUITECTURA-BD-LARAVEL.md).
- **Matriz funcional F0:** [docs/FASE-0-MATRIZ-FUNCIONAL.md](docs/FASE-0-MATRIZ-FUNCIONAL.md).
- **Requerimiento vinculante empresa/sector/libros SUNAT:** [docs/F3-EMPRESAS-SECTORES-Y-LIBROS-SUNAT.md](docs/F3-EMPRESAS-SECTORES-Y-LIBROS-SUNAT.md).
- **Preflight y respaldo F0:** `php backend/scripts/phase0-preflight.php` y `backend/scripts/phase0-backup.sh` (este último no ejecutado aún).
- **Comando de diagnóstico F0:** `php artisan contabilidad:auditar-fase0` (solo lectura; sin mutaciones).
- Referencias internas: `plan-contable-2019.md`, `plan-contable-2026.md`, `tablas-sunat.md`, [inventario SEE/PLE/INEI](backend/database/reference_data/README-SEE.md) y [auditoría de fuentes](backend/database/reference_data/AUDITORIA-SEE-2026-10-24.md).
- Guías oficiales a comprobar en F0: [SUNAT](https://www.sunat.gob.pe/), [MEF — Consejo Normativo de Contabilidad](https://www.gob.pe/mef), [Supabase RLS](https://supabase.com/docs/guides/database/postgres/row-level-security), [Laravel](https://laravel.com/docs/11.x).
- **Control de versiones:** **v2.5 — 2026-10-25 — Tabla PLE 32 migrada y 52/52 tests PHP PASS (632 aserciones), Tabla 33 preparada pendiente de migración, 8/32 sin cambio**; **v2.4 — 2026-10-25 — Tabla PLE 32 preparada como consulta histórica, migración y PHP pendientes; F6.1 y 8/32 sin cambio**; **v2.3 — 2026-10-25 — hoja de ruta y checklist F6 reconciliados con migraciones PLE 27/28/30 y 50 tests PASS, sin adelantar el conteo 8/32**; **v2.2 — 2026-10-23 — cierre F3.1 8/32, PUT CIIU 4923 auditado ID 83 y verificado directamente en Neon DEV; pendiente F3.3 maestros**; **v2.1 — 2026-10-23 — reconciliación checklist 7/32, pruebas F3.4/F3.5 y asiento ID 52 persistido, evidencia de rendimiento 17,43 s**; **v2.0 — 2026-10-22 — checklist reconciliado 5/32, F2.3h certificado, prueba manual sin GitHub Actions, archivo histórico**; v1.7 — 2026-10-19 — Control estricto de decimales y credenciales de migración; v1.6 — 2026-10-19 — Cambios funcionales de seguridad y precisión en Laravel/Vue; v1.5 — 2026-10-19 — Preflight, respaldo no destructivo y matriz F0; v1.4 — 2026-10-19 — Laravel como único gestor de esquema y auditoría F0 read-only; v1.3 — 2026-10-19 — Workflow CI estático y riesgo runner; v1.2 — 2026-10-19 — Política de base única y F0 SQL; v1.1 — 2026-10-19 — Inicio F0 y enlace de diagnóstico; v1.0 — 2026-10-19 — plan aprobado para documentación previa a Fase 0. Los ajustes futuros deben registrar fecha, motivo y relación con decisiones/hallazgos.

**Estado vigente 2026-10-25:** ver [sección 10](#10-checklist-de-seguimiento): **8/32 (25%)**, asiento de prueba ID 52 persistido en Neon DEV; F3.4/F3.5 PASS, referencias F6 parcialmente validadas, modalidad de pruebas manual y 0/4 hitos formalmente aprobados. [Historial del estado al 19/10](docs/HISTORIAL-PLAN-MAESTRO-2026-10.md).



## Seguimiento de validación · 24/10/2026

**Evidencia recibida · 24/10/2026:** `CostCenterMasterCrudTest` **10/10 PASS, 105 aserciones, 364,12 s**, ejecución manual del usuario contra Neon DEV. Incluye protección de matriz, sin casos omitidos. Capturas del usuario confirman apertura de anexos, historial fiscal y centros de costo; consulta de CC-ADM/CC-VTA en empresa 4 y sidebar sin duplicado tras `e067b77`. No certifican altas/ediciones/desactivaciones en navegador, cambio de empresa ni permisos visuales. F3.3 sigue abierta, **8/32 (25%)**.

La consulta del catálogo SUNAT se normaliza en el cliente HTTP para mostrar el nombre cuando la API entrega `name` en lugar de `description`; corrige la etiqueta vacía observada en el formulario de anexos. No modifica códigos ni datos persistidos.

**Evidencia manual F3.3 · 24/10/2026 — áreas por partida:** PowerShell Windows, `migrate --database=pgsql_migrations --path=database/migrations/2026_10_24_100000_add_journal_line_areas.php --force` devolvió `Nothing to migrate` (sin DDL ejecutado en ese comando); `JournalAreaRequirementTest` **2/2 PASS, 5 aserciones, 0,28 s** y `JournalAreaDimensionTest` **5/5 PASS, 44 aserciones, 120,87 s (Exit Code 0)** con PHP 8.5.12 / PHPUnit 12.5.33. La evidencia acredita las pruebas Laravel del incremento y el contrato mínimo de catálogos. No se adjuntó salida del diagnóstico de conexión ni del verificador del checklist. **F3.3 sigue [ ]; 8/32 (25%)**, a la espera de aceptación visual, verificación directa FK/concurrencia y escenarios multisectoriales. **Ajuste Vue posterior:** confirmación de registro visible después de limpiar el editor; un fallo de actualización de historial no se reporta como fallo del POST ya confirmado. El usuario confirmó después del ajuste `pnpm test:unit` **33/33 PASS (0 fallidas)** y `pnpm build` **PASS (vue-tsc -b + Vite 6.4.4, 1.630 módulos, 2,97 s)**. El flujo de confirmación sigue **sin aceptación visual ni prueba automatizada específica**. [Detalle](docs/F3-3-AREAS-EN-PARTIDAS.md).

**Aceptación visual parcial F3.3 · 24/10/2026:** captura del editor de asientos recibida; cambio entre empresas DEMO confirmado sin arrastre del borrador (**PASS puntual**). Detectadas dimensiones antiguas no limpiadas al cambiar la cuenta y panel de TC excesivamente grande. Ajuste Vue publicado: `resetAccountDimensions` limpia centro/anexo/área organizativa/flujo al cambiar cuenta; centros y anexos obligatorios se muestran directamente y los opcionales bajo acciones «+»; TC compacto y editable para cada divisa. Dos pruebas adicionales incorporadas al conjunto frontend (**35 esperadas, sin ejecución reportada aún**); `pnpm test:unit` y `pnpm build` deben repetirse antes de aceptar la corrección. Las **33/33 PASS** son de la versión anterior a este ajuste. La aceptación visual completa, POST ficticio/extorno autorizado, FK/concurrencia y maestros siguen pendientes: **F3.3 [ ], 8/32 (25%)**. [Guía y evidencia](docs/F3-3-AREAS-EN-PARTIDAS.md).


**Cambio de especificación F3.3 · 24/10/2026 (pendiente de pruebas):** el usuario rechazó la selección voluntaria de dimensiones de partida. Nuevo contrato estricto: mostrar/exigir centro si `requires_cost_center` o `has_automatic_destination`; anexo si `requires_auxiliary` o `entity_requirement_type != NONE`; flujo si `requires_cash_flow_area`; área organizativa si el **nuevo campo** `requires_company_area`. Cuando no corresponda, no permitir IDs. Actualizados Vue, validación HTTP y servicio POST, pruebas PHP y JS. Migración **aditiva** `2026_10_24_120000_add_account_requires_company_area.php` pendiente de aplicar por el usuario a Neon DEV; default FALSE, ninguna cuenta anterior se configura automáticamente, asientos históricos preservados. **Los 35/35 tests frontend, build y Unit/Feature PHP previamente aprobados son de la versión anterior; esta revisión nueva aún requiere instalación controlada, Unit/Feature y build manuales**. No ejecutar `migrate:fresh`, no modificar producción; F3.3 [ ], avance **8/32 (25%)**. [Especificación actualizada](docs/F3-3-AREAS-EN-PARTIDAS.md).

**Validación de reglas estrictas F3.3 (24/10/2026, salida del usuario):** nueva migración organizativa ejecutada y registrada lote **28 Ran**; diagnóstico local de Neon DEV **PASS de configuración (sin conexión SQL)**; tests backend **15/15 PASS (109 aserciones)** distribuidos en áreas Unit 3/3, anexos Unit 2/2, áreas Feature 6/6 y anexos Feature 4/4; frontend **37/37 tests PASS**. La compilación `pnpm build` falló por **TS2741 en useAccountTree.ts:202** (faltaba `requires_company_area` en el nodo nuevo); corregido tanto al crear como actualizar un nodo local en la rama `main`, con aserción de regresión incorporada sin aumentar el conteo. **Build pendiente de nueva ejecución; no se declara PASS tras el cambio.** El checklist sigue 8/32 (25%) y F3.3 sin cerrar. [Detalle](docs/F3-3-AREAS-EN-PARTIDAS.md).

**Hallazgos de interfaz F3.3 · 24/10/2026 (cambios posteriores a las 37/37 pruebas):** la evidencia visual del usuario muestra **latencia en varias peticiones GET de 2–17 s** bajo Laravel `artisan serve` y el número de campos de entrada en cero pese a importes 10/10. Cambios preparados en `main`: `JournalAccountCombobox.vue` con búsqueda local y 40 resultados como máximo; captura monetaria mediante `input.value` string (evita conversión de Vue `input[type=number]` a flotantes); un único GET `journal-entries/editor-bootstrap` con `Server-Timing` y lectura de historial solo al abrir la pestaña; catálogo interno y selección real de **subdiarios** independiente de `entry_type` (General, Compras, Ventas, Caja, Bancos, Planillas, Ajustes, Apertura/Cierre). Migración aditiva **`2026_10_24_130000_add_journal_entry_subdiary.php`** con columna `journal_entries.subdiary_code`, preservación en extornos y default `GENERAL` para compatibilidad histórica. **Migración de subdiarios ejecutada manualmente por el usuario el 24/10/2026: `DONE` (908,49 ms)** tras preflight `Pending` + columna ausente (`false`) y prueba Unit del delimitador **1/1 PASS (5 aserciones)**. Verificación SQL posterior **Ran + true**, Feature **9/9 PASS (70 aserciones)**, frontend **39/39 PASS** y compilación **PASS (1633 módulos, 2,55 s)** confirmados por el usuario. Mejora real de velocidad **pendiente de medición**. El selector de subdiarios funciona con catálogo PHP estático: **no existe aún maestro CRUD por empresa**. [Propuesta de administración](docs/F3-3-RENDIMIENTO-AUTOCOMPLETE-SUBDIARIOS.md). No ejecutada por ChatGPT. No se modifica la numeración por período fiscal ni se declara catálogo SUNAT oficial. [Diseño y validación](docs/F3-3-RENDIMIENTO-AUTOCOMPLETE-SUBDIARIOS.md). F3.3 sigue [ ], **8/32 (25%)**.

**F3.3 · Maestro de subdiarios y corrección visual (24/10/2026):** el usuario solicitó administrar subdiarios por empresa y corregir el solapamiento del formulario. Preparada la migración **`2026_10_24_140000_create_company_subdiaries.php`** (NO aplicada; tabla `company_subdiaries`, 8 códigos existentes por empresa, RLS FORCE y FK compuesta `journal_entries(company_id, subdiary_code)`, sin reescribir asientos). API con creación, renombrado y activación/desactivación, permisos por empresa, selección de activos en el Voucher y extornos históricos sin revalidar estado. Agregado módulo **Maestro de subdiarios** al menú. En el editor, autocomplete y anexo renderizan mediante `Teleport` fuera de la tabla; ancho mínimo estable y scroll horizontal con indicación. **Pendientes:** preflight Neon DEV, respaldo, migración específica, pruebas PHP `CompanySubdiaryMasterTest` + regresión de áreas/anexos, frontend **41 pruebas esperadas**, `pnpm build` y aceptación visual en navegador. No se declara PASS posterior ni mejora de tiempos sin mediciones. [Especificación y protocolo](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md). **F3.3 [ ], 8/32 (25%).**

**Evidencia recibida F3.3 · Maestro de subdiarios y UI, 24/10/2026:** el usuario ejecutó migración `2026_10_24_140000_create_company_subdiaries.php` → **DONE (~1 s)**. Pruebas: Unit `CompanySubdiaryMigrationSqlTest` **1/1 PASS, 8 aserciones**; Feature `CompanySubdiaryMasterTest` **3/3 PASS, 35 aserciones**, `JournalAreaDimensionTest` **10/10 PASS, 75 aserciones** y `JournalEntityDimensionTest` **4/4 PASS, 30 aserciones** (**17/17 Feature, 140 aserciones**); `pnpm test:unit` **41/41 PASS**; `pnpm build` **PASS, 1.635 módulos, 2,52 s**. **Falta** salida independiente de `check-company-subdiaries-schema.php --check` (tras ese comando el usuario pegó un bloque de PHPUnit, no el resultado RLS/FK), aceptación visual en navegador y mediciones de rendimiento. No ejecutar de nuevo la migración. Los cambios siguen en `main`; **F3.3 [ ], 8/32 (25%)**, sin alterar la contabilidad aprobada previamente. [Detalle de validación](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md).

**Captura UX y rendimiento F3.3 · 24/10/2026:** el usuario mostró editor-bootstrap HTTP 200 en **5,98 s**, tamaño **~505 kB**, y ventana de anexos centrada de forma insuficiente, mientras el Libro Diario requería scroll para ver Haber/USD por diseño de ancho mínimo 1.800 px. Cambios en `main`: voucher a **fila principal de cuenta/glosa/importes PEN+USD y subfila opcional únicamente para dimensiones exigidas**, mínimo **1.040 px**; modal de anexos centrado y con lista propia desplazable; `editor-bootstrap` recupera una **proyección de diez campos por cuenta** en lugar de todos los campos del maestro, sin cambiar el catálogo que usan otros módulos ni el motor POST. Contrato frontend tipado `JournalEditorAccount` y pruebas actualizadas (frontend **43 previstas**, Feature áreas **10 con cinco aserciones nuevas**). **Aún no hay resultados manuales para esta versión ni nueva medición de `Server-Timing`**, por lo que no se declara mejora efectiva de velocidad ni aprobación visual final. Sin cambios de Neon/migraciones; F3.3 [ ], **8/32 (25%)**. [Detalle](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md).

**Validación incremental F3.3 · Editor compacto y DTO, 24/10/2026:** Laravel Feature `JournalAreaDimensionTest` **10/10 PASS, 80 aserciones**; `pnpm build` **PASS (1.635 módulos, 2,59 s)**. `pnpm test:unit` **42/43** inicialmente por error de ruta en test `journal-area.test.mjs:149` (`../../../backend` apuntaba a `C:\Proyectos\backend`), no por fallo del backend ni de Vue. Ruta corregida en `main` a `../../backend` y guardia `existsSync`. **Repetir test frontend: 43/43 aún sin evidencia.** Sin migración adicional y sin certificar reducción de 5,98 s/505 kB ni aceptación visual; F3.3 [ ], avance **8/32 (25%)**.

**Medición F3.3 de carga 24/10/2026 — 353 kB / 6,24 s:** captura de Chrome confirma `editor-bootstrap` HTTP 200, **353 kB en 6,24 s** frente a 505 kB en 5,98 s (−152 kB / −30,1 % de transferencia, **+0,26 s / +4,3 % de duración**). En una navegación previa Plan→Diario aparecen solicitudes de catálogos, árbol y configuración con acumulación hasta 22,74 s; falta `Server-Timing` para atribuir las esperas. Actualizado en `main`: **carga de seis catálogos del Plan de Cuentas solo al abrir modal de alta/edición**; `editor-bootstrap` amplía sus tiempos a `schema_accounts`, `schema_subdiaries`, `subdiaries` y `controller_total`, sin filtrar consultas ni credenciales. Dos tests Node añadidos (**45/45 esperados, aún NO ejecutados**), Feature bootstrap agrega aserciones de cabecera dentro de las 10 pruebas existentes. **Sin migraciones ni cambios contables**. Pendiente comprobar `pnpm test:unit`, `pnpm build`, Feature de bootstrap y medir `Server-Timing`/TTFB; velocidad real aún no mejorada de manera demostrable. F3.3 [ ], 8/32 (25 %). [Guía](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md).

**F3.3 · Diagnóstico y reducción de consultas (24/10/2026):** el usuario aportó `editor-bootstrap` **6,41 s en Chrome**, **353 kB**, `controller_total=3586,1 ms`, y etapas `schema_accounts=289,9`, `accounts=662,2`, `company_areas=297,1`, `cash_flow_areas=291,8`, `next_number=298,6`, `exchange_rates=875,4`, `cost_centers=290,1`, `schema_subdiaries=288,5`, `subdiaries=292,3` ms. Muchas llamadas remotas ~290 ms indican coste elevado por ida/vuelta, sin atribuir aún la totalidad de la demora al servidor Neon. En `main` se preparó **un SELECT SQL con `jsonb_agg` para 5 catálogos, `company_id` explícito + PostgreSQL FORCE RLS**, quitando dos consultas de introspección del bootstrap sin tocar migraciones, asientos ni tipos de cambio. `Server-Timing` ahora informa `catalogs_sql`, `next_number`, `exchange_rates`, `controller_total` y el middleware agrega `tenant_total` (este último incluye al controlador; no sumar ambas cifras). Se incorporó prueba cross-tenant; **11 pruebas Feature de áreas y 46 frontend previstas, `pnpm build` y duración real pendientes**. [Guía técnica](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md). **F3.3 [ ], 8/32 (25 %).**

**F3.3 · Tiempos después del batch de catálogos (24/10/2026):** captura Chrome **TTFB 4,11 s**, descarga **2,78 ms**; `Server-Timing`: `catalogs_sql=681,7 ms`, `next_number=291,1 ms`, `exchange_rates=868,2 ms`, `controller_total=1841,0 ms`, `tenant_total=2608,6 ms`. Frente a 6,41 s previos, mejora visible aproximada de 2,30 s (36 %) y reducción de controlador desde 3586,1 a 1841,0 ms (49 %). `tenant_total - controller_total` ≈767,6 ms; entre Chrome TTFB y tenant ≈1501 ms adicionales, todavía sin atribución directa. Nuevo cambio en `main`, **sin migraciones**: `GetCompanyExchangeRatesController` reemplaza eager-load de `currencies` por JOIN directo preservando exacto/histórico/default, y el nuevo middleware `JournalRequestTiming` añade cronómetro `request_total` que abarca ruta/autenticación/contexto. Pruebas para PEN/USD/EUR añadidas (**12 Feature previstas**) y test Node (**47 frontend previstas**); **no ejecutadas aún en Windows** ni medido el nuevo resultado. No se modifica el POST ni los asientos históricos. F3.3 [ ], **8/32 (25 %)**. [Documentación](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md).

**F3.3 · 3.ª medición y perfil de autorización (24/10/2026):** Chrome `Waiting=3,81 s`, descarga 2,43 ms; `Server-Timing`: `catalogs_sql=684,4 ms`, `next_number=291,9 ms`, `exchange_rates=582,4 ms`, `controller_total=1558,8 ms`, `tenant_total=2330,7 ms`, `request_total=3794,5 ms`. vs. medición previa: tipos de cambio −285,8 ms (≈33 %); controlador −282,2 ms (≈15 %), TTFB Chrome de 4,11 s a 3,81 s (~7 %). **Validación confirmada:** frontend **47/47 PASS**, compilación **PASS (1635 módulos, 3,16 s)**, PHP lint para FX y `JournalRequestTiming` PASS, Feature `JournalAreaDimensionTest` **12/12 PASS, 114 aserciones (261,70 s)**. Persisten ~1463,8 ms fuera de `tenant_total` y ~771,9 ms entre `tenant_total` y controlador. En `main` se agregó instrumentación segura `post_auth_total` (middleware tras Sanctum y antes del tenant) y `tenant_membership` (consulta activa, sin caché), con pruebas nuevas previstas: frontend **48/48**, Feature **12** con nuevas aserciones, **sin ejecución posterior confirmada**. Sin migraciones ni alteración de permisos/RLS. F3.3 sigue [ ], **8/32 (25 %)**. [Evidencia](docs/F3-3-MAESTRO-SUBDIARIOS-UX.md).

---

## Seguimiento reconciliado · 30/12/2026 (estado de desarrollo local PostgreSQL 18)

> **Sin modificar el conteo formal 8/32 (25%) del checklist** (las casillas solo se marcan tras aceptación integral), se registra el avance real implementado en `main` durante noviembre–diciembre 2026 para evitar desfase documental:

- **EEFF, ECP, Flujo de Efectivo y Notas NIIF (F5/F7):** vistas y API multiempresa con estructuras configurables, Flujo de Efectivo directo/indirecto, ECP con totales protegidos, Balance de Comprobación formal y borradores de Notas NIIF por revisión (`company_niif_note_revisions`).
- **Cierre Tributario Anual 2025 (FV 710):** expediente por revisión (`company_annual_tax_close_revisions`), 39 reparos de referencia, conciliación del Balance de Comprobación con el mayor y propuesta de asientos hacia el Diario ([CIERRE-TRIBUTARIO-ANUAL.md](docs/CIERRE-TRIBUTARIO-ANUAL.md)).
- **Calendario SUNAT, Agenda Mensual y DAOT/PDB (F5/F6):** perfil tributario por RUC (`company_sunat_calendar_profiles`), agenda mensual con alertas (`company_monthly_work_revisions`), revisiones DAOT (`company_daot_document_reviews`) y generación de archivos PDB Exportadores.
- **Auxiliares iniciales (F7 parcial):** simuladores con persistencia por revisión (`company_financial_auxiliary_revisions`) para Préstamos recibidos (NIIF 9 / costo amortizado) y Activos Fijos 2025 en PEN ([F7](docs/F7-PLAN-INTEGRAL-NIIF-NPIF-PRESTAMOS-ACTIVOS-FIJOS.md)).
- **Planillas — Etapa 1 (módulo independiente):** fichas por vigencia mensual, parámetros históricos (`RMV`, `UIT`, tasas `AFP`), asistencia diaria, cálculo mensual con provisiones estimadas, vacaciones, CTS/gratificaciones, exportación `.jor` y AFPnet ([GESTION-PLANILLAS.md](docs/GESTION-PLANILLAS.md)).
- **Higiene local 30/12/2026:** alineación de `DB_MIGRATIONS_HOST`/`DB_MIGRATIONS_PORT` en `backend/.env` hacia PostgreSQL 18 local (`127.0.0.1:55433`), aplicación controlada con `--path` de las migraciones de noviembre pendientes (`company_niif_note_revisions`, `company_annual_tax_close_revisions`, `company_financial_auxiliary_revisions`, `company_sunat_calendar_profiles`, `company_monthly_work_revisions`, `company_daot_document_reviews`) y verificación TLS en `SunatCurrentExchangeRateClient` mediante `composer/ca-bundle` (20/20 pruebas FX PASS).
- **Siguiente foco acordado:** Planillas — Etapa 2 (`.rem` PDT PLAME, cálculo asistido de 5ta categoría Art. 40 RLIR, trazabilidad Planilla ↔ Asiento registrado, liquidación por cese y rectificaciones auditadas).
