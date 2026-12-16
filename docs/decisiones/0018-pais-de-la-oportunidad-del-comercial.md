# ADR 0018 — El país de la oportunidad es el de su comercial

- Estado: aceptada (2026-12-16, v2.1)

## Contexto

`oportunidades.pais_id` existía pero ningún formulario lo rellenaba, y el informe «Por país y moneda»
agrupaba por el país de la ficha del cliente. La empresa organiza la venta por país del equipo
comercial: una oportunidad pertenece al país del comercial responsable (no al de quien prepara la oferta
ni al del cliente).

## Decisión

- El país de la oportunidad se **deriva** del comercial (`vendedores.pais_id`); no se elige a mano.
  El formulario lo muestra en un campo de solo lectura que cambia al elegir el comercial.
- Se **guarda** en `oportunidades.pais_id` (`PaisDelComercial`) al crear, editar o importar la
  oportunidad, y se **recalcula** cuando cambia el país de un comercial (Equipo o importación de
  Equipo): sus oportunidades lo siguen. Así nunca hay dos verdades.
- La sincronización no toca `updated_at`: no es un cambio hecho por un usuario en la oportunidad.
- La migración 0006 aplica la regla a las oportunidades existentes.
- El informe «Por país y moneda» agrupa por `oportunidades.pais_id`.

## Consecuencias

- Un comercial sin país deja sus oportunidades «(sin país)» hasta que se le asigne uno en Equipo.
- Si un comercial se traslada de país, su histórico se mueve con él. Si algún día se quiere congelar el
  país de las oportunidades cerradas, bastará con excluirlas en `PaisDelComercial`.
