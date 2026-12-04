"""Utilidades compartidas por los scripts de la escena 3D de AgroYa (Blender).

Convenciones: 1 unidad de Blender = 1 metro, Z arriba. El exportador glTF
convierte a Y arriba. Todo con nombre descriptivo y dentro de su colección.
"""
import bpy
import math
import os

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SALIDA = os.path.join(RAIZ, "salida")
os.makedirs(SALIDA, exist_ok=True)


def lineal(valor_srgb):
    """Componente sRGB (0-1) a lineal."""
    return valor_srgb / 12.92 if valor_srgb <= 0.04045 else ((valor_srgb + 0.055) / 1.055) ** 2.4


def hex_a_rgba(hexa, alfa=1.0):
    hexa = hexa.lstrip("#")
    r, g, b = (int(hexa[i:i + 2], 16) / 255 for i in (0, 2, 4))
    return (lineal(r), lineal(g), lineal(b), alfa)


def limpiar_escena():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    for coleccion in list(bpy.data.collections):
        bpy.data.collections.remove(coleccion)


def coleccion(nombre, padre=None):
    if nombre in bpy.data.collections:
        return bpy.data.collections[nombre]
    col = bpy.data.collections.new(nombre)
    (padre or bpy.context.scene.collection).children.link(col)
    return col


def mover_a(obj, col):
    for c in list(obj.users_collection):
        c.objects.unlink(obj)
    col.objects.link(obj)


def malla_desde_arrays(nombre, vertices, caras, col):
    malla = bpy.data.meshes.new(nombre)
    malla.from_pydata(vertices, [], caras)
    malla.update()
    obj = bpy.data.objects.new(nombre, malla)
    col.objects.link(obj)
    try:
        malla.shade_smooth()
    except Exception:
        for p in malla.polygons:
            p.use_smooth = True
    return obj


# ---- nodos ---------------------------------------------------------------

def nodo(arbol, tipo, x=0, y=0, **props):
    n = arbol.nodes.new(tipo)
    n.location = (x, y)
    for clave, valor in props.items():
        setattr(n, clave, valor)
    return n


def entrada(n, nombre, valor):
    n.inputs[nombre].default_value = valor


def enlazar(arbol, desde, hacia):
    arbol.links.new(desde, hacia)


def rampa(arbol, paradas, x=0, y=0):
    """ColorRamp con paradas [(posicion, rgba), ...]."""
    r = nodo(arbol, "ShaderNodeValToRGB", x, y)
    elementos = r.color_ramp.elements
    while len(elementos) > 2:
        elementos.remove(elementos[-1])
    elementos[0].position, elementos[0].color = paradas[0]
    elementos[1].position, elementos[1].color = paradas[1]
    for pos, color in paradas[2:]:
        e = elementos.new(pos)
        e.color = color
    return r


def render_cycles(ruta, ancho, alto, muestras, camara=None, exposicion=0.0, look="None"):
    sc = bpy.context.scene
    sc.render.engine = "CYCLES"
    sc.cycles.device = "CPU"
    sc.cycles.samples = muestras
    sc.cycles.use_denoising = True
    sc.cycles.denoiser = "OPENIMAGEDENOISE"
    sc.cycles.max_bounces = 6
    sc.cycles.diffuse_bounces = 3
    sc.cycles.glossy_bounces = 3
    sc.cycles.volume_bounces = 1
    sc.cycles.transmission_bounces = 4
    sc.render.resolution_x, sc.render.resolution_y = ancho, alto
    sc.render.resolution_percentage = 100
    sc.render.film_transparent = False
    sc.view_settings.view_transform = "AgX"
    sc.view_settings.exposure = exposicion
    try:
        sc.view_settings.look = look
    except TypeError:
        print("LOOK_NO_DISPONIBLE", look)
    if camara is not None:
        sc.camera = camara
    sc.render.filepath = ruta
    sc.render.image_settings.file_format = "PNG"
    bpy.ops.render.render(write_still=True)


# ---- estado del cultivo: estresado -> protegido ---------------------------------
# Franja que ya recorrió el dron: |x - xc| < semiancho, desde y0 hacia adelante, con
# borde suave (~0,9 m). Dentro: tierra húmeda y soya de verde profundo; fuera: tierra
# seca y polvorienta y soya pálida. En la web esto es la máscara de «zona tratada».
ZONA_TRATADA = dict(xc=-2.0, semiancho=3.2, y0=6.0, borde=0.9)


def mascara_tratada(arbol, posicion, x=0, y=0):
    """Devuelve el socket (0-1) de 'tratado' para una posición del mundo."""
    z = ZONA_TRATADA
    sep = nodo(arbol, "ShaderNodeSeparateXYZ", x, y)
    enlazar(arbol, posicion, sep.inputs["Vector"])
    dx = nodo(arbol, "ShaderNodeMath", x + 180, y + 80, operation="SUBTRACT")
    enlazar(arbol, sep.outputs["X"], dx.inputs[0])
    dx.inputs[1].default_value = z["xc"]
    ab = nodo(arbol, "ShaderNodeMath", x + 340, y + 80, operation="ABSOLUTE")
    enlazar(arbol, dx.outputs[0], ab.inputs[0])
    mx = nodo(arbol, "ShaderNodeMapRange", x + 500, y + 80)
    mx.clamp = True
    entrada(mx, "From Min", z["semiancho"] + z["borde"]); entrada(mx, "From Max", z["semiancho"] - z["borde"])
    entrada(mx, "To Min", 0.0); entrada(mx, "To Max", 1.0)
    enlazar(arbol, ab.outputs[0], mx.inputs["Value"])
    my = nodo(arbol, "ShaderNodeMapRange", x + 500, y - 120)
    my.clamp = True
    entrada(my, "From Min", z["y0"] - z["borde"]); entrada(my, "From Max", z["y0"] + z["borde"])
    entrada(my, "To Min", 0.0); entrada(my, "To Max", 1.0)
    enlazar(arbol, sep.outputs["Y"], my.inputs["Value"])
    prod = nodo(arbol, "ShaderNodeMath", x + 700, y, operation="MULTIPLY")
    enlazar(arbol, mx.outputs["Result"], prod.inputs[0])
    enlazar(arbol, my.outputs["Result"], prod.inputs[1])
    return prod.outputs[0]


def mezclar_color(arbol, a, b, factor, x=0, y=0):
    """Mezcla RGBA por índice de socket (evita la ambigüedad de nombres del nodo Mix). Devuelve el socket de color."""
    n = nodo(arbol, "ShaderNodeMix", x, y, data_type="RGBA")
    enlazar(arbol, factor, n.inputs[0])
    for idx, v in ((6, a), (7, b)):
        if isinstance(v, tuple):
            n.inputs[idx].default_value = v
        else:
            enlazar(arbol, v, n.inputs[idx])
    return n.outputs[2]
