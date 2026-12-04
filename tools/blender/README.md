# Escena 3D de AgroYa en Blender

Scripts de Python (`bpy`) que construyen por etapas la escena de campo de soya al amanecer y exportan los recursos `.glb` para la web (`resources/js/sitio/escena/`). Probado con Blender 4.5 LTS; usa solo Cycles, Geometry/Shader Nodes y el exportador glTF, que existen también en 5.x.

## Uso

Desde la raíz del repositorio:

```bash
/Applications/Blender.app/Contents/MacOS/Blender -b --factory-startup \
  -P tools/blender/construir_escena.py -- --etapa 4 --exportar --exportar-recursos \
  --render --cam hero --ancho 1280 --alto 720 --muestras 64 --exposicion -0.8 --sol-rot -2 --sol-elev 5
```

Cada corrida reconstruye la escena desde cero hasta `--etapa N` y guarda `salida/scene_agroya.blend`.

| Etapa | Script | Contenido |
|---|---|---|
| 1 | `etapa1_terreno.py` | Terreno con surcos cada 0,5 m, relieve suave, ~8.000 terrones y tierra rojiza PBR |
| 2 | `etapa2_soya.py` | Planta de soya (tallo, pecíolos, hojas trifoliadas con nervaduras), LOD0 y LOD1, siembra en hileras |
| 3 | `etapa3_dron.py` | Dron agrícola octocóptero coaxial inspirado en la clase Agras, con contrato `rotor_*` / `boquilla_*` |
| 4 | `etapa4_atmosfera.py` | Dosel lejano, árboles del horizonte, bruma volumétrica y rocío (plumas + gotas) |
| 5 | `etapa5_exportar.py` | `soybean.glb` y `terrain.glb` (con texturas) |

`ambiente.py` define el cielo de amanecer y las cámaras (`general`, `cerca`, `planta`, `dron`, `hero`). `lib/comun.py` tiene las utilidades compartidas.

Opciones útiles: `--sin-campo` (sin siembra, rápido), `--sin-bruma`, `--sin-rocio`, `--cam`, `--look`.

## Salidas (`salida/`)

`scene_agroya.blend` (no se versiona: pesa >100 MB), `drone.glb`, `terrain.glb`, `soybean.glb`, `texturas/` y los renders `render_*.png`.

## Notas

- Unidades: 1 u = 1 m, Z arriba; el exportador convierte a Y arriba. El frente del dron es -Y en Blender (+Z en glTF).
- Los colores del logo (naranja `#fd6b00`, verde `#217c33`) se usan atenuados y solo en franjas finas del dron; el resto es natural de campo.
- Al cambiar el espacio de color de una imagen en `bpy`, hay que hacerlo **antes** de escribir los píxeles: después los borra.
- Los renders de comprobación son de baja muestra (CPU, Mac Intel); los finales conviene correrlos con más muestras o en un equipo con GPU.
