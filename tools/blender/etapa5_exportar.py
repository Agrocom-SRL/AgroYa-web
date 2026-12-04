"""Etapa 5: exporta los recursos para la web (glTF binario, Y arriba).

- `soybean.glb`: las 8 variantes de la planta (`soya_v6_var0`..`var7`), todas en el
  origen, con sus dos materiales y las texturas de hoja (albedo + normal, 512 px).
- `terrain.glb`: terreno de 140 x 100 m con el mismo relieve de la escena (~18.000
  triángulos) y los surcos y terrones en textura tileable (albedo + normal de
  512 px que cubre 4 x 4 m, UV en metros / 4). Los surcos no van en la malla: no se
  pueden muestrear a 0,5 m en un modelo ligero.
"""
import os
import numpy as np
import bpy
from lib.comun import coleccion, SALIDA, hex_a_rgba
from etapa1_terreno import relieve, ruido_suave, PASO_SURCO

TILE = 4.0      # m que cubre una repetición de la textura de tierra
TEXEL = 512


def _exportar(objetos, ruta, **extra):
    bpy.ops.object.select_all(action="DESELECT")
    for o in objetos:
        o.select_set(True)
    bpy.ops.export_scene.gltf(filepath=ruta, export_format="GLB", use_selection=True, export_apply=True, export_yup=True,
                              export_cameras=False, export_lights=False, export_animations=False, **extra)


def exportar_soya(mallas, ruta=None, hoja_sana=None):
    """Exporta con la hoja sana (la de la escena mezcla estado con la posición; eso lo hace la web en el sombreador)."""
    ruta = ruta or os.path.join(SALIDA, "soybean.glb")
    previos = {}
    if hoja_sana is not None:
        for m in mallas:
            previos[m] = m.materials[1]
            m.materials[1] = hoja_sana
    col = coleccion("99_Exportacion_Temporal")
    temporales = []
    for i, m in enumerate(mallas):
        o = bpy.data.objects.new(m.name, m)
        col.objects.link(o)
        temporales.append(o)
    _exportar(temporales, ruta)
    for o in temporales:
        bpy.data.objects.remove(o)
    bpy.data.collections.remove(col)
    for m, mat in previos.items():
        m.materials[1] = mat
    return ruta


def exportar_estado_cultivo(ruta=None):
    """Parámetros del contraste estresado -> protegido, para que la web los replique en el sombreador."""
    import json
    from lib.comun import ZONA_TRATADA
    ruta = ruta or os.path.join(SALIDA, "estado_cultivo.json")
    datos = {
        "descripcion": "Contraste cultivo estresado -> protegido. En la web la máscara de zona tratada la escribe la trayectoria del dron; aquí está la referencia de la escena de Blender.",
        "zona_tratada_blender": ZONA_TRATADA,
        "hoja": {"textura_sana": "soya_hoja_albedo", "textura_estres": "soya_hoja_albedo_estres", "rugosidad_estres": 0.66, "rugosidad_sana": 0.44},
        "suelo": {"seco_polvo": "#b88055", "mezcla_seca": 0.72, "humedo": "#1f0b07", "mezcla_humeda": 0.45, "rugosidad_seca": 1.0, "rugosidad_humeda": 0.78},
        "dosel_lejano": {"estres": ["#7f9042", "#98a24d"], "sano": ["#2f6322", "#467f2c"]},
    }
    with open(ruta, "w") as f:
        json.dump(datos, f, indent=2, ensure_ascii=False)
    return ruta


def _texturas_tierra():
    n = TEXEL
    u = (np.arange(n) + 0.5) / n * TILE            # metros dentro del tile
    X, Y = np.meshgrid(u, u)
    onda = 0.5 + 0.5 * np.cos(2 * np.pi * X / PASO_SURCO)      # 1 camellón, 0 fondo (periodo exacto en el tile)
    perfil = np.power(onda, 0.7)
    terron = 1.0 - np.abs(ruido_suave((n, n), 0.06 / (TILE / n), 5))
    terron2 = 1.0 - np.abs(ruido_suave((n, n), 0.025 / (TILE / n), 6))
    manchas = ruido_suave((n, n), 0.8 / (TILE / n), 7) * 0.5 + 0.5
    altura = 0.075 * perfil + 0.02 * (terron - 0.5) * (0.4 + 0.6 * onda) + 0.008 * (terron2 - 0.5)
    seco_claro, seco_base, humedo = (np.array([int(h[i:i + 2], 16) / 255 for i in (1, 3, 5)]) for h in ("#6a2a18", "#47201a", "#1f0b07"))
    base = seco_base * (1 - manchas[..., None]) + seco_claro * manchas[..., None]
    hum = np.clip((1 - onda) * 0.9, 0, 1)[..., None]
    alb = base * (1 - hum) + humedo * hum
    alb *= (0.85 + 0.3 * (terron2[..., None] - 0.5) * 0.6 + 0.15 * (terron[..., None] - 0.5))
    alb = np.clip(alb, 0, 1)
    gy, gx = np.gradient(altura / (TILE / n))
    nrm = np.stack([-gx * 2.2, -gy * 2.2, np.ones_like(gx)], -1)
    nrm /= np.linalg.norm(nrm, axis=-1, keepdims=True)
    return alb, nrm * 0.5 + 0.5


def _imagen(nombre, datos, espacio):
    img = bpy.data.images.new(nombre, TEXEL, TEXEL, alpha=False)
    img.colorspace_settings.name = espacio      # antes de escribir los píxeles (si no, se borran)
    rgba = np.concatenate([datos, np.ones((TEXEL, TEXEL, 1))], -1).astype(np.float32)
    img.pixels.foreach_set(rgba.ravel())
    carpeta = os.path.join(SALIDA, "texturas")
    os.makedirs(carpeta, exist_ok=True)
    img.filepath_raw = os.path.join(carpeta, f"{nombre}.png")
    img.file_format = "PNG"
    img.save()
    return img


def exportar_terreno(ruta=None, ancho=140.0, fondo=100.0, paso=1.25):
    ruta = ruta or os.path.join(SALIDA, "terrain.glb")
    alb, nrm = _texturas_tierra()
    i_alb, i_nrm = _imagen("tierra_albedo", alb, "sRGB"), _imagen("tierra_normal", nrm, "Non-Color")
    mat = bpy.data.materials.new("MAT_Tierra_Colorada_Web")
    mat.use_nodes = True
    nt = mat.node_tree
    b = nt.nodes["Principled BSDF"]
    b.inputs["Roughness"].default_value = 0.95
    b.inputs["Specular IOR Level"].default_value = 0.1
    t1 = nt.nodes.new("ShaderNodeTexImage"); t1.image = i_alb
    t2 = nt.nodes.new("ShaderNodeTexImage"); t2.image = i_nrm
    nm = nt.nodes.new("ShaderNodeNormalMap")
    nt.links.new(t1.outputs["Color"], b.inputs["Base Color"])
    nt.links.new(t2.outputs["Color"], nm.inputs["Color"])
    nt.links.new(nm.outputs["Normal"], b.inputs["Normal"])

    nx, ny = int(ancho / paso) + 1, int(fondo / paso) + 1
    xs, ys = np.linspace(-ancho / 2, ancho / 2, nx), np.linspace(-fondo / 2, fondo / 2, ny)
    X, Y = np.meshgrid(xs, ys)
    Z = relieve(X, Y)
    V = np.column_stack([X.ravel(), Y.ravel(), Z.ravel()])
    idx = np.arange(nx * ny).reshape(ny, nx)
    F = np.column_stack([idx[:-1, :-1].ravel(), idx[:-1, 1:].ravel(), idx[1:, 1:].ravel(), idx[1:, :-1].ravel()])
    me = bpy.data.meshes.new("terreno_web")
    me.from_pydata(V.tolist(), [], F.tolist())
    me.update()
    for p in me.polygons:
        p.use_smooth = True
    uv = me.uv_layers.new(name="UVMapa")
    lazo = np.array([l.vertex_index for l in me.loops], dtype=np.int32)
    uv.data.foreach_set("uv", (V[lazo][:, :2] / TILE).ravel())
    me.materials.append(mat)
    col = coleccion("99_Exportacion_Temporal")
    ob = bpy.data.objects.new("terreno_web", me)
    col.objects.link(ob)
    _exportar([ob], ruta)
    bpy.data.objects.remove(ob)
    bpy.data.collections.remove(col)
    return ruta
