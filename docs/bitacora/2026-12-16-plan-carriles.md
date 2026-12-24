## 2026-12-16 21:52 — Plan de carriles de Mapa de red e Inventario (Irving, 21:30 vía Cowork)

- Lista congelada: lo aprobado hoy de Mapa de red e Inventario. Lo nuevo va a la siguiente ola.
- Fuera de Mapa de red e Inventario no se despacha nada (orden de las 21:22): 121 items retenidos con
  `excluir_pool_automatico=1` y `automatizacion_override=manual`, sin cambiar su estado
  (lista en /home/meganet/circuito/respaldos/freno-foco-modulo-20261216.txt). #3133 retenido hasta nueva orden.
- Carriles (cadenas con `depende_de`, una terminal por carril):
  - barra y capas: #3115 → #3090
  - cliente y nomenclatura: #3106 → #3123 → #3125
  - datos y comandos: #3127, #3128 → #3118 → #3126
  - zona y municipio: #3121 → #3122 → #3099 → #3100 → #3101
  - flujo Proyectos→Red: #3095, #3096, #3097
  - circuito: #3135, #3136
  - rack y equipos (21:43): #3137 → #3143 → #3144 (esta espera también a #3060)
  - ODF y bandeja de llegada (21:43): #3141 → #3142 (opción A de #2234, a confirmar por Irving)
- Mezclas en tandas de ramas de carriles distintos, con una sola corrida de pruebas.
- #3052 no se mezcla: #3039 puso la bandeja dentro del ODF y su ajuste de alto ya no aplica.
