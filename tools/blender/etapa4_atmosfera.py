"""Etapa 4: dosel lejano, horizonte, bruma de amanecer y rocío de fumigación.

- Dosel lejano: el suelo grande pasa a un material de cultivo cerrado con
  surcos que se desvanecen con la distancia (evita el moiré).
- Horizonte: anillo de árboles en copas irregulares a 300-380 m.
- Bruma: volumen bajo (0-14 m) cuya densidad cae con la altura y dispersa hacia
  adelante, para que el sol bajo la encienda.
- Rocío: bajo cada boquilla, una pluma volumétrica cónica (neblina fina a
  contraluz) y ~1.000 gotas reales de 1,5-4,5 mm. Todo cuelga de los vacíos
  `boquilla_*` del dron, así que sigue su movimiento.
"""
import numpy as np
import bpy
import bmesh
from math import pi
from lib.comun import coleccion, hex_a_rgba, nodo, entrada, enlazar, mascara_tratada, mezclar_color
from etapa1_terreno import relieve

H_PLUMA = 2.4     # m que baja el rocío hasta el cultivo
R_PLUMA = 0.80    # m de radio de cada pluma en la base


def _op(nt, operacion, a=None, b=None, x=0, y=0, limitar=False):
    n = nodo(nt, "ShaderNodeMath", x, y, operation=operacion)
    n.use_clamp = limitar
    for i, v in enumerate((a, b)):
        if v is None:
            continue
        if isinstance(v, (int, float)):
            n.inputs[i].default_value = v
        else:
            enlazar(nt, v, n.inputs[i])
    return n


# ---- dosel lejano ----------------------------------------------------------

def material_dosel():
    mat = bpy.data.materials.new("MAT_Soya_Dosel_Lejano")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()
    salida = nodo(nt, "ShaderNodeOutputMaterial", 1200, 0)
    bsdf = nodo(nt, "ShaderNodeBsdfPrincipled", 950, 0)
    enlazar(nt, bsdf.outputs["BSDF"], salida.inputs["Surface"])
    entrada(bsdf, "Roughness", 1.0)
    entrada(bsdf, "Specular IOR Level", 0.0)
    coord = nodo(nt, "ShaderNodeTexCoord", -900, 0)
    sep = nodo(nt, "ShaderNodeSeparateXYZ", -700, 0)
    enlazar(nt, coord.outputs["Object"], sep.inputs["Vector"])
    # Surcos cada 0,5 m (onda senoidal en X); el contraste se pierde con la distancia.
    fase = _op(nt, "MULTIPLY", sep.outputs["X"], 2 * pi / 0.5, -500, 200)
    seno = _op(nt, "SINE", fase.outputs[0], None, -320, 200)
    fila = _op(nt, "MULTIPLY_ADD", seno.outputs[0], 0.5, -150, 200)
    fila.inputs[2].default_value = 0.5
    camara = nodo(nt, "ShaderNodeCameraData", -700, -250)
    desv = nodo(nt, "ShaderNodeMapRange", -450, -250)
    entrada(desv, "From Min", 50.0); entrada(desv, "From Max", 240.0)
    entrada(desv, "To Min", 1.0); entrada(desv, "To Max", 0.0)
    desv.clamp = True
    enlazar(nt, camara.outputs["View Z Depth"], desv.inputs["Value"])
    ruido = nodo(nt, "ShaderNodeTexNoise", -700, -520, noise_dimensions="3D")
    entrada(ruido, "Scale", 0.35); entrada(ruido, "Detail", 6.0)
    enlazar(nt, coord.outputs["Object"], ruido.inputs["Vector"])
    verde_a, verde_b, sombra = hex_a_rgba("#467f2c"), hex_a_rgba("#2f6322"), hex_a_rgba("#16300f")
    m1 = nodo(nt, "ShaderNodeMix", -150, -300, data_type="RGBA")
    entrada(m1, "A", verde_b); entrada(m1, "B", verde_a)
    enlazar(nt, ruido.outputs["Fac"], m1.inputs["Factor"])
    hueco = _op(nt, "SUBTRACT", 1.0, fila.outputs[0], 60, 100)
    fuerza = _op(nt, "MULTIPLY", hueco.outputs[0], desv.outputs["Result"], 230, 100)
    fuerza2 = _op(nt, "MULTIPLY", fuerza.outputs[0], 0.75, 400, 100)
    # Estado: fuera de la franja tratada el cultivo es pálido; dentro, verde profundo.
    pal_a, pal_b = hex_a_rgba("#98a24d"), hex_a_rgba("#7f9042")
    m1e = nodo(nt, "ShaderNodeMix", -150, -520, data_type="RGBA")
    entrada(m1e, "A", pal_b); entrada(m1e, "B", pal_a)
    enlazar(nt, ruido.outputs["Fac"], m1e.inputs["Factor"])
    tratado = mascara_tratada(nt, coord.outputs["Object"], -900, -900)
    estado = mezclar_color(nt, m1e.outputs["Result"], m1.outputs["Result"], tratado, 60, -420)
    m2 = nodo(nt, "ShaderNodeMix", 600, -100, data_type="RGBA")
    entrada(m2, "B", sombra)
    enlazar(nt, fuerza2.outputs[0], m2.inputs["Factor"])
    enlazar(nt, estado, m2.inputs["A"])
    enlazar(nt, m2.outputs["Result"], bsdf.inputs["Base Color"])
    return mat


def aplicar_dosel(lejano):
    lejano.data.materials.clear()
    lejano.data.materials.append(material_dosel())


# ---- horizonte ---------------------------------------------------------------

def arboles_horizonte(col, n=520, semilla=31):
    rng = np.random.default_rng(semilla)
    mat = bpy.data.materials.new("MAT_Arbol_Horizonte")
    mat.use_nodes = True
    b = mat.node_tree.nodes["Principled BSDF"]
    b.inputs["Base Color"].default_value = hex_a_rgba("#27421f")
    b.inputs["Roughness"].default_value = 0.92
    mallas = []
    for k in range(4):
        # Copa = 5 esferas irregulares fusionadas, con ruido por vértice (racimos de hojas).
        bm = bmesh.new()
        for _ in range(5):
            c = (rng.uniform(-0.7, 0.7), rng.uniform(-0.7, 0.7), rng.uniform(-0.1, 0.6))
            r = rng.uniform(0.5, 0.9)
            bmesh.ops.create_icosphere(bm, subdivisions=3, radius=r, matrix=__import__("mathutils").Matrix.Translation(c))
        for v in bm.verts:
            v.co *= 1.0 + rng.uniform(-0.12, 0.12)
            v.co.z = max(v.co.z, -0.2)
        me = bpy.data.meshes.new(f"arbol_horizonte_{k}")
        bm.to_mesh(me)
        bm.free()
        for p in me.polygons:
            p.use_smooth = True
        me.materials.append(mat)
        mallas.append(me)
    for i in range(n):
        ang = rng.uniform(0, 2 * pi)
        r = rng.uniform(420, 560)
        x, y = r * np.cos(ang), r * np.sin(ang)
        s = rng.uniform(5, 12) * (1.6 if rng.uniform() < 0.12 else 1.0)
        ob = bpy.data.objects.new(f"arbol_horizonte_{i}", mallas[rng.integers(len(mallas))])
        ob.location = (x, y, float(relieve(x, y)) + s * 0.1)
        ob.scale = (s * rng.uniform(0.8, 1.4), s * rng.uniform(0.8, 1.4), s * rng.uniform(0.7, 1.5))
        ob.rotation_euler[2] = rng.uniform(0, 2 * pi)
        col.objects.link(ob)


# ---- bruma ---------------------------------------------------------------------

def bruma(col, densidad=0.010):
    bm = bmesh.new()
    bmesh.ops.create_cube(bm, size=1.0)
    for v in bm.verts:
        v.co.x *= 420.0; v.co.y *= 360.0; v.co.z *= 14.0
    me = bpy.data.meshes.new("bruma_ambiental")
    bm.to_mesh(me)
    bm.free()
    ob = bpy.data.objects.new("bruma_ambiental", me)
    ob.location = (0, 110, 7.0 - 0.5)
    col.objects.link(ob)
    mat = bpy.data.materials.new("MAT_Bruma_Amanecer")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()
    salida = nodo(nt, "ShaderNodeOutputMaterial", 900, 0)
    disp = nodo(nt, "ShaderNodeVolumeScatter", 650, 0)
    entrada(disp, "Color", hex_a_rgba("#fff0dc"))
    entrada(disp, "Anisotropy", 0.62)
    enlazar(nt, disp.outputs["Volume"], salida.inputs["Volume"])
    geo = nodo(nt, "ShaderNodeNewGeometry", -600, 0)
    sep = nodo(nt, "ShaderNodeSeparateXYZ", -400, 0)
    enlazar(nt, geo.outputs["Position"], sep.inputs["Vector"])
    caida = _op(nt, "MULTIPLY", sep.outputs["Z"], -1 / 3.2, -200, 100)
    expo = _op(nt, "EXPONENT", caida.outputs[0], None, -20, 100)
    ruido = nodo(nt, "ShaderNodeTexNoise", -400, -250, noise_dimensions="3D")
    entrada(ruido, "Scale", 0.06); entrada(ruido, "Detail", 3.0)
    enlazar(nt, geo.outputs["Position"], ruido.inputs["Vector"])
    var = _op(nt, "MULTIPLY_ADD", ruido.outputs["Fac"], 0.9, 160, -150)
    var.inputs[2].default_value = 0.45
    base = _op(nt, "MULTIPLY", expo.outputs[0], densidad, 200, 100)
    dens = _op(nt, "MULTIPLY", base.outputs[0], var.outputs[0], 420, 0)
    enlazar(nt, dens.outputs[0], disp.inputs["Density"])
    me.materials.append(mat)
    return ob


# ---- rocío -----------------------------------------------------------------------

def material_pluma():
    mat = bpy.data.materials.new("MAT_Rocio_Pluma")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()
    salida = nodo(nt, "ShaderNodeOutputMaterial", 1300, 0)
    disp = nodo(nt, "ShaderNodeVolumeScatter", 1050, 0)
    entrada(disp, "Color", hex_a_rgba("#ffe6b8"))
    entrada(disp, "Anisotropy", 0.78)
    enlazar(nt, disp.outputs["Volume"], salida.inputs["Volume"])
    tc = nodo(nt, "ShaderNodeTexCoord", -900, 0)
    sep = nodo(nt, "ShaderNodeSeparateXYZ", -700, 0)
    enlazar(nt, tc.outputs["Object"], sep.inputs["Vector"])
    plano = nodo(nt, "ShaderNodeCombineXYZ", -520, 150)
    enlazar(nt, sep.outputs["X"], plano.inputs["X"])
    enlazar(nt, sep.outputs["Y"], plano.inputs["Y"])
    r = nodo(nt, "ShaderNodeVectorMath", -340, 150, operation="LENGTH")
    enlazar(nt, plano.outputs["Vector"], r.inputs[0])
    t = _op(nt, "MULTIPLY", sep.outputs["Z"], -1.0 / H_PLUMA, -520, -100, limitar=True)
    rz0 = _op(nt, "MULTIPLY", t.outputs[0], R_PLUMA - 0.05, -340, -100)
    rz = _op(nt, "ADD", rz0.outputs[0], 0.05, -170, -100)
    cociente = _op(nt, "DIVIDE", r.outputs["Value"], rz.outputs[0], 0, 100)
    radial = _op(nt, "SUBTRACT", 1.0, cociente.outputs[0], 170, 100, limitar=True)
    radial2 = _op(nt, "POWER", radial.outputs[0], 1.3, 340, 100)
    ruido = nodo(nt, "ShaderNodeTexNoise", -520, -380, noise_dimensions="3D")
    entrada(ruido, "Scale", 1.0); entrada(ruido, "Detail", 5.0)
    # Vetas verticales: el ruido se estira a lo largo de la caída del rocío.
    mapa = nodo(nt, "ShaderNodeMapping", -700, -380)
    entrada(mapa, "Scale", (8.0, 8.0, 1.6))
    enlazar(nt, tc.outputs["Object"], mapa.inputs["Vector"])
    enlazar(nt, mapa.outputs["Vector"], ruido.inputs["Vector"])
    gran = _op(nt, "MULTIPLY_ADD", ruido.outputs["Fac"], 1.1, 0, -300)
    gran.inputs[2].default_value = 0.25
    # Densidad: máxima junto a la boquilla y cada vez más fina al caer (gotas dispersas).
    resto = _op(nt, "SUBTRACT", 1.0, t.outputs[0], -170, -230, limitar=True)
    potencia = _op(nt, "POWER", resto.outputs[0], 1.1, -20, -230)
    caida = _op(nt, "MULTIPLY_ADD", potencia.outputs[0], 0.9, 150, -230)
    caida.inputs[2].default_value = 0.06
    a = _op(nt, "MULTIPLY", radial2.outputs[0], gran.outputs[0], 560, 0)
    b = _op(nt, "MULTIPLY", a.outputs[0], caida.outputs[0], 760, 0)
    d = _op(nt, "MULTIPLY", b.outputs[0], 3.4, 930, 0)
    enlazar(nt, d.outputs[0], disp.inputs["Density"])
    return mat


def material_gotas():
    mat = bpy.data.materials.new("MAT_Rocio_Gota")
    mat.use_nodes = True
    b = mat.node_tree.nodes["Principled BSDF"]
    b.inputs["Base Color"].default_value = (1, 1, 1, 1)
    b.inputs["Roughness"].default_value = 0.0
    b.inputs["IOR"].default_value = 1.33
    b.inputs["Transmission Weight"].default_value = 1.0
    return mat


def _cono(nombre, col, padre, mat):
    bm = bmesh.new()
    bmesh.ops.create_cone(bm, cap_ends=True, cap_tris=False, segments=40, radius1=R_PLUMA, radius2=0.05, depth=H_PLUMA)
    for v in bm.verts:
        v.co.z -= H_PLUMA / 2
    me = bpy.data.meshes.new(nombre)
    bm.to_mesh(me)
    bm.free()
    ob = bpy.data.objects.new(nombre, me)
    me.materials.append(mat)
    ob.parent = padre
    col.objects.link(ob)
    return ob


def _gotas(nombre, col, padre, mat, rng, n=1100):
    bm = bmesh.new()
    bmesh.ops.create_icosphere(bm, subdivisions=1, radius=1.0)
    plantilla = np.array([v.co[:] for v in bm.verts])
    idx = {v: i for i, v in enumerate(bm.verts)}
    caras = np.array([[idx[v] for v in f.verts] for f in bm.faces])
    bm.free()
    t = rng.random(n) ** 1.6
    z = -t * H_PLUMA
    rz = 0.05 + (R_PLUMA - 0.05) * t
    ang = rng.uniform(0, 2 * pi, n)
    rr = rz * np.sqrt(rng.random(n)) * 0.92
    centros = np.stack([rr * np.cos(ang), rr * np.sin(ang), z], -1)
    radios = rng.uniform(0.0015, 0.0045, n)
    V = (plantilla[None] * radios[:, None, None] + centros[:, None]).reshape(-1, 3)
    F = (caras[None] + (np.arange(n) * len(plantilla))[:, None, None]).reshape(-1, 3)
    me = bpy.data.meshes.new(nombre)
    me.from_pydata(V.tolist(), [], F.tolist())
    me.update()
    for p in me.polygons:
        p.use_smooth = True
    me.materials.append(mat)
    ob = bpy.data.objects.new(nombre, me)
    ob.parent = padre
    col.objects.link(ob)
    return ob


def rocio(col):
    rng = np.random.default_rng(77)
    m_pluma, m_gota = material_pluma(), material_gotas()
    for i in range(4):
        boquilla = bpy.data.objects[f"boquilla_{i}"]
        _cono(f"rocio_pluma_{i}", col, boquilla, m_pluma)
        _gotas(f"rocio_gotas_{i}", col, boquilla, m_gota, rng)


def construir(lejano=None, con_bruma=True, con_rocio=True, **_):
    col = coleccion("04_Atmosfera")
    hor = coleccion("05_Horizonte")
    if lejano is not None:
        aplicar_dosel(lejano)
    arboles_horizonte(hor)
    if con_bruma:
        bruma(col)
    if con_rocio:
        rocio(col)
    return {}
