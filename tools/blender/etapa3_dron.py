"""Etapa 3: dron agrícola octocóptero coaxial, inspirado en la clase Agras T40/T50.

Inspirado, no réplica: configuración genérica de la categoría (cuatro brazos
diagonales con motor y dos hélices coaxiales cada uno, tanque de ~40 L sobre el
fuselaje, cuatro boquillas centrífugas, patines tubulares, radares, luces de
posición) con la librea de AgroYa y sin logotipos ni marcas de terceros.

Contrato con la web (`resources/js/sitio/escena/dron.js`):
- Frente hacia -Y de Blender (= +Z en glTF), Z arriba (= +Y en glTF), origen en el centro del cuerpo.
- Objetos `rotor_*`: giran sobre su eje vertical local; su origen está en el eje del motor.
  Los hijos (palas y cubo) NO llevan nombre `rotor*`, para que no giren dos veces.
- Vacíos `boquilla_*` (solo ellos llevan ese prefijo): de ahí sale el rocío. Las piezas físicas son `atomizador_*`.
"""
import os
import numpy as np
import bpy
import bmesh
from math import radians
from mathutils import Vector
from lib.comun import coleccion, hex_a_rgba, SALIDA
from etapa2_soya import tubo

# Colores del logo (naranja #fd6b00, verde #217c33) atenuados a un tono natural de campo,
# usados solo en franjas finas: el resto del dron es blanco, gris y negro.
AMBAR = "#cf6a22"
VERDE = "#2c6a36"
R_MOTOR = 0.74        # posición diagonal de cada motor (±R, ±R)
LARGO_PALA = 0.58


# ---- materiales -------------------------------------------------------------

def _mat(nombre, hexa, rug=0.5, met=0.0, **extra):
    m = bpy.data.materials.new(nombre)
    m.use_nodes = True
    b = m.node_tree.nodes["Principled BSDF"]
    b.inputs["Base Color"].default_value = hex_a_rgba(hexa)
    b.inputs["Roughness"].default_value = rug
    b.inputs["Metallic"].default_value = met
    for clave, valor in extra.items():
        b.inputs[clave.replace("_", " ")].default_value = valor
    return m


def materiales():
    return {
        "blanco": _mat("MAT_Dron_Carcasa_Blanca", "#e9edeb", 0.34, 0.0, Coat_Weight=0.25, Coat_Roughness=0.08),
        "gris": _mat("MAT_Dron_Carcasa_Gris", "#868e93", 0.42, 0.0, Coat_Weight=0.1),
        "negro": _mat("MAT_Dron_Plastico_Negro", "#15181a", 0.52),
        "carbono": _mat("MAT_Dron_Fibra_Carbono", "#1d2023", 0.28, 0.0, Coat_Weight=0.35, Coat_Roughness=0.1),
        "metal": _mat("MAT_Dron_Metal_Motor", "#33383c", 0.34, 0.85),
        "helice": _mat("MAT_Dron_Helice", "#202427", 0.38, 0.0, Coat_Weight=0.2),
        "ambar": _mat("MAT_Dron_Acento_Ambar", AMBAR, 0.42),
        "verde": _mat("MAT_Dron_Acento_Verde", VERDE, 0.45),
        "vidrio": _mat("MAT_Dron_Vidrio_Sensor", "#04070a", 0.06, 0.0, Coat_Weight=0.5, Coat_Roughness=0.03),
        "goma": _mat("MAT_Dron_Goma", "#0c0d0e", 0.85),
        "led_rojo": _mat("MAT_Dron_Led_Rojo", "#ff1a1a", 0.3, 0.0, Emission_Color=hex_a_rgba("#ff1a1a"), Emission_Strength=8.0),
        "led_verde": _mat("MAT_Dron_Led_Verde", "#1aff4a", 0.3, 0.0, Emission_Color=hex_a_rgba("#1aff4a"), Emission_Strength=8.0),
    }


# ---- primitivas --------------------------------------------------------------

def _obj(nombre, bm, col, mat, padre, loc=(0, 0, 0), rot=(0, 0, 0), suave=True):
    me = bpy.data.meshes.new(nombre)
    bm.to_mesh(me)
    bm.free()
    for p in me.polygons:
        p.use_smooth = suave
    ob = bpy.data.objects.new(nombre, me)
    col.objects.link(ob)
    if mat:
        me.materials.append(mat)
    ob.location, ob.rotation_euler = loc, rot
    ob.parent = padre
    return ob


def _bisel(ob, ancho, seg=3):
    m = ob.modifiers.new("Bisel", "BEVEL")
    m.width, m.segments = ancho, seg
    m.limit_method = "ANGLE"
    m.angle_limit = radians(35)
    m.harden_normals = True


def caja(nombre, tam, loc, mat, col, padre, rot=(0, 0, 0), b=0.012):
    bm = bmesh.new()
    bmesh.ops.create_cube(bm, size=1.0)
    for v in bm.verts:
        v.co.x *= tam[0]; v.co.y *= tam[1]; v.co.z *= tam[2]
    ob = _obj(nombre, bm, col, mat, padre, loc, rot)
    _bisel(ob, b)
    return ob


def cilindro(nombre, r, h, loc, mat, col, padre, rot=(0, 0, 0), seg=32, b=0.0025, r2=None):
    bm = bmesh.new()
    bmesh.ops.create_cone(bm, cap_ends=True, cap_tris=False, segments=seg, radius1=r, radius2=r if r2 is None else r2, depth=h)
    ob = _obj(nombre, bm, col, mat, padre, loc, rot)
    if b:
        _bisel(ob, b, 2)
    return ob


def esfera(nombre, r, loc, mat, col, padre):
    bm = bmesh.new()
    bmesh.ops.create_uvsphere(bm, u_segments=16, v_segments=10, radius=r)
    return _obj(nombre, bm, col, mat, padre, loc)


def girar_hacia(direccion):
    """Euler que alinea el eje Z de un cilindro con `direccion`."""
    return Vector((0, 0, 1)).rotation_difference(Vector(direccion).normalized()).to_euler()


def suavizar(pts, n=6):
    P = np.array(pts, float)
    P = np.vstack([P[0] * 2 - P[1], P, P[-1] * 2 - P[-2]])
    out = []
    for i in range(1, len(P) - 2):
        for t in np.linspace(0, 1, n, endpoint=False):
            out.append(0.5 * (2 * P[i] + (-P[i - 1] + P[i + 1]) * t + (2 * P[i - 1] - 5 * P[i] + 4 * P[i + 1] - P[i + 2]) * t ** 2
                              + (-P[i - 1] + 3 * P[i] - 3 * P[i + 1] + P[i + 2]) * t ** 3))
    out.append(P[-2])
    return np.array(out)


def tuberia(nombre, puntos, radio, mat, col, padre, lados=10, suave_n=0):
    pts = suavizar(puntos, suave_n) if suave_n else np.array(puntos, float)
    radios = np.full(len(pts), radio) if np.isscalar(radio) else np.interp(np.linspace(0, 1, len(pts)), np.linspace(0, 1, len(radio)), radio)
    V, F = tubo(pts, radios, lados)
    n = len(pts)
    F = [list(f) for f in F] + [list(range(lados))[::-1], list(range((n - 1) * lados, n * lados))]
    me = bpy.data.meshes.new(nombre)
    me.from_pydata(V.tolist(), [], F)
    me.update()
    for p in me.polygons:
        p.use_smooth = True
    ob = bpy.data.objects.new(nombre, me)
    col.objects.link(ob)
    me.materials.append(mat)
    ob.parent = padre
    return ob


def geometria_palas(largo=LARGO_PALA, hub=0.04, cuerda0=0.088, cuerda1=0.044, espesor=0.009, torsion=radians(11), ns=18, np_=14):
    """Dos palas con perfil lenticular, cuerda que se afina y torsión hacia la raíz."""
    th = np.linspace(0, 2 * np.pi, np_, endpoint=False)
    anillos = []
    for si in np.linspace(0, 1, ns):
        r = hub + si * (largo - hub)
        c = (cuerda0 * (1 - si) + cuerda1 * si) * (1 - 0.35 * si ** 6)
        tors = torsion * (1 - si) ** 1.3
        px = (0.5 + 0.5 * np.cos(th) - 0.38) * c
        pz = 0.5 * espesor * (1 - 0.55 * si) * np.sin(th)
        anillos.append(np.stack([np.full_like(px, r), px * np.cos(tors) - pz * np.sin(tors), px * np.sin(tors) + pz * np.cos(tors)], -1))
    V = np.concatenate(anillos)
    F = []
    for i in range(ns - 1):
        for j in range(np_):
            a, b = i * np_ + j, i * np_ + (j + 1) % np_
            F.append([a, b, b + np_, a + np_])
    F.append(list(range(np_))[::-1])
    F.append(list(range((ns - 1) * np_, ns * np_)))
    # Segunda pala: giro de 180° sobre el eje vertical.
    V2 = V * np.array([-1, -1, 1])
    F2 = [[i + len(V) for i in f[::-1]] for f in F]
    return np.concatenate([V, V2]), F + F2


# ---- ensamblaje ----------------------------------------------------------------

def construir(**_):
    col = coleccion("03_Dron")
    M = materiales()
    raiz = bpy.data.objects.new("DRON_Agras_AgroYa", None)
    col.objects.link(raiz)
    P = dict(col=col, padre=raiz)

    # Fuselaje y tanque.
    caja("fuselaje_inferior", (0.52, 0.62, 0.20), (0, 0, 0), M["gris"], b=0.04, **P)
    caja("fuselaje_cuello", (0.50, 0.58, 0.04), (0, 0, 0.11), M["negro"], b=0.01, **P)
    caja("tanque_40L", (0.56, 0.60, 0.30), (0, -0.01, 0.275), M["blanco"], b=0.065, **P)
    caja("tanque_franja_ambar", (0.578, 0.04, 0.10), (0, -0.215, 0.285), M["ambar"], b=0.01, **P)
    caja("tanque_franja_verde", (0.578, 0.014, 0.10), (0, -0.25, 0.285), M["verde"], b=0.006, **P)
    cilindro("tanque_boca_llenado", 0.058, 0.035, (-0.14, -0.06, 0.435), M["gris"], **P)
    cilindro("tanque_tapa", 0.046, 0.05, (-0.14, -0.06, 0.47), M["negro"], **P, b=0.006)
    cilindro("tanque_ventila", 0.026, 0.04, (0.14, -0.10, 0.43), M["negro"], **P)
    caja("bateria", (0.26, 0.21, 0.17), (0, 0.375, -0.005), M["negro"], b=0.02, **P)
    caja("bateria_franja", (0.262, 0.03, 0.03), (0, 0.375, 0.055), M["ambar"], b=0.006, **P)
    caja("bomba_aspersion", (0.12, 0.10, 0.07), (0, -0.02, -0.135), M["gris"], b=0.012, **P)
    # Sensores.
    caja("radar_frontal", (0.17, 0.05, 0.075), (0, -0.335, -0.02), M["vidrio"], b=0.012, **P)
    caja("radar_trasero", (0.17, 0.05, 0.075), (0, 0.505, 0.02), M["vidrio"], b=0.012, **P)
    caja("camara_fpv_cuerpo", (0.075, 0.05, 0.055), (0, -0.33, 0.095), M["negro"], b=0.01, **P)
    cilindro("camara_fpv_lente", 0.017, 0.02, (0, -0.362, 0.095), M["vidrio"], **P, rot=(radians(90), 0, 0))
    cilindro("gps_rtk_mastil", 0.012, 0.09, (0, 0.215, 0.47), M["negro"], **P)
    cilindro("gps_rtk_antena", 0.052, 0.03, (0, 0.215, 0.525), M["gris"], **P, b=0.006)

    # Brazos, motores, rotores coaxiales, boquillas, mangueras, luces.
    for i, (sx, sy) in enumerate([(-1, -1), (1, -1), (1, 1), (-1, 1)]):
        raiz_b = Vector((sx * 0.27, sy * 0.31, 0.04))
        punta = Vector((sx * R_MOTOR, sy * R_MOTOR, 0.04))
        d = (punta - raiz_b).normalized()
        cilindro(f"junta_brazo_{i}", 0.062, 0.11, (raiz_b.x, raiz_b.y, 0.04), M["metal"], **P, b=0.004)
        cilindro(f"brazo_collar_{i}", 0.048, 0.20, tuple(raiz_b + d * 0.14), M["negro"], **P, rot=girar_hacia(d), b=0.004)
        tuberia(f"brazo_{i}", [tuple(raiz_b + d * 0.1), tuple(punta)], 0.030, M["carbono"], lados=14, **P)

        mx, my = punta.x, punta.y
        cilindro(f"motor_{i}", 0.074, 0.19, (mx, my, 0.095), M["metal"], **P, b=0.004)
        cilindro(f"motor_{i}_collar", 0.083, 0.022, (mx, my, 0.06), M["negro"], **P, b=0.004)
        cilindro(f"motor_{i}_tapa", 0.05, 0.02, (mx, my, 0.195), M["negro"], **P, b=0.004)

        # Hélices coaxiales: la inferior girada 90° respecto de la superior.
        Vp, Fp = geometria_palas()
        for nombre_rotor, z, giro in (("superior", 0.238, 0.0), ("inferior", 0.196, radians(90))):
            rotor = bpy.data.objects.new(f"rotor_{i}_{nombre_rotor}", None)
            rotor.location = (mx, my, z)
            rotor.rotation_euler = (0, 0, giro)
            rotor.parent = raiz
            col.objects.link(rotor)
            me = bpy.data.meshes.new(f"palas_{i}_{nombre_rotor}")
            me.from_pydata(Vp.tolist(), [], Fp)
            me.update()
            for p in me.polygons:
                p.use_smooth = True
            palas = bpy.data.objects.new(f"palas_{i}_{nombre_rotor}", me)
            col.objects.link(palas)
            me.materials.append(M["helice"])
            palas.parent = rotor
            cilindro(f"cubo_{i}_{nombre_rotor}", 0.04, 0.03, (0, 0, 0), M["metal"], col=col, padre=rotor, b=0.004)
            if nombre_rotor == "superior":
                cilindro(f"cubo_{i}_{nombre_rotor}_tuerca", 0.022, 0.026, (0, 0, 0.026), M["metal"], col=col, padre=rotor, b=0.003, r2=0.014)

        # Boquilla centrífuga bajo el motor, con soporte y manguera desde la bomba.
        tuberia(f"atomizador_{i}_soporte", [(mx, my, 0.03), (mx * 0.985, my * 0.985, -0.08), (mx * 0.985, my * 0.985, -0.17)], 0.013, M["carbono"], lados=8, **P)
        cilindro(f"atomizador_{i}_motor", 0.034, 0.075, (mx * 0.985, my * 0.985, -0.205), M["negro"], **P, b=0.004)
        cilindro(f"atomizador_{i}_disco", 0.058, 0.012, (mx * 0.985, my * 0.985, -0.255), M["gris"], **P, b=0.002, r2=0.045)
        vacio = bpy.data.objects.new(f"boquilla_{i}", None)
        vacio.empty_display_size = 0.05
        vacio.location = (mx * 0.985, my * 0.985, -0.265)
        vacio.parent = raiz
        col.objects.link(vacio)
        tuberia(f"manguera_{i}", [(sx * 0.07, -0.02, -0.15), (sx * 0.2, sy * 0.2, -0.12), (mx * 0.5, my * 0.5, -0.045), (mx * 0.93, my * 0.93, -0.06), (mx * 0.985, my * 0.985, -0.185)],
                0.0075, M["negro"], lados=7, suave_n=4, **P)
        # Luz de posición: verde delante, roja detrás.
        t = 0.82
        esfera(f"luz_posicion_{i}", 0.016, tuple(raiz_b + (punta - raiz_b) * t + Vector((0, 0, 0.034))), M["led_verde"] if sy < 0 else M["led_rojo"], col, raiz)
    # Antenas de enlace en los brazos traseros.
    for sx in (-1, 1):
        cilindro(f"antena_{sx}", 0.008, 0.20, (sx * 0.34, 0.44, 0.17), M["negro"], **P, rot=(0, radians(sx * 12), 0), b=0)

    # Tren de aterrizaje: dos patines tubulares con patas inclinadas y travesaño.
    for lado in (-1, 1):
        patin = [(lado * 0.42, -0.70, -0.52), (lado * 0.42, -0.66, -0.60), (lado * 0.42, -0.54, -0.636), (lado * 0.42, 0.54, -0.636), (lado * 0.42, 0.66, -0.60), (lado * 0.42, 0.70, -0.52)]
        tuberia(f"patin_{'izq' if lado < 0 else 'der'}", patin, 0.017, M["carbono"], lados=10, suave_n=6, **P)
        for y in (-0.29, 0.29):
            tuberia(f"pata_{'izq' if lado < 0 else 'der'}_{'del' if y < 0 else 'tra'}", [(lado * 0.21, y, -0.10), (lado * 0.30, y, -0.34), (lado * 0.42, y, -0.636)], 0.017, M["carbono"], lados=10, **P)
            cilindro(f"pata_anclaje_{lado}_{y}", 0.032, 0.05, (lado * 0.21, y, -0.10), M["metal"], **P, b=0.003)
        tuberia(f"travesano_{'izq' if lado < 0 else 'der'}", [(lado * 0.30, -0.29, -0.34), (lado * 0.30, 0.29, -0.34)], 0.012, M["carbono"], lados=8, **P)

    return {"raiz": raiz, "coleccion": col}


def posicionar(raiz, x, y, z, yaw_deg=0.0, cabeceo_deg=0.0):
    raiz.location = (x, y, z)
    raiz.rotation_euler = (radians(cabeceo_deg), 0, radians(yaw_deg))


def exportar_dron(raiz, ruta):
    """Exporta la jerarquía del dron a glTF binario (Y arriba, modificadores aplicados)."""
    bpy.ops.object.select_all(action="DESELECT")
    raiz.select_set(True)
    for ob in raiz.children_recursive:
        ob.select_set(True)
    posicion_previa = (raiz.location.copy(), raiz.rotation_euler.copy())
    raiz.location, raiz.rotation_euler = (0, 0, 0), (0, 0, 0)
    bpy.context.view_layer.update()
    bpy.ops.export_scene.gltf(filepath=ruta, export_format="GLB", use_selection=True, export_apply=True, export_yup=True,
                              export_cameras=False, export_lights=False, export_animations=False, export_image_format="AUTO")
    raiz.location, raiz.rotation_euler = posicion_previa
