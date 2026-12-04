"""Etapa 2: planta de soya (Glycine max) y siembra en hileras.

La planta es geometría real, no cartulinas: tallo y pecíolos como tubos, hojas
trifoliadas (tres folíolos ovados con pliegue en el nervio central, caída y
borde ondulado) y un par de hojas unifoliadas en la base. Las nervaduras y el
relieve de la hoja salen de dos texturas generadas por código (albedo y normal)
que sirven igual para el render y para el `.glb`.

Estadios: `v6` (~40 cm, el de la escena de fumigación) y `r2` (~75 cm, dosel cerrado).
"""
import numpy as np
import bpy
from lib.comun import coleccion, SALIDA, hex_a_rgba, nodo, entrada, enlazar, mascara_tratada, mezclar_color
from etapa1_terreno import relieve, surcos, ruido_suave, PASO_SURCO
import os

ESTADIOS = {
    #        altura, nudos, largo folíolo, ancho/largo
    "v6": dict(altura=0.30, nudos=8, largo=0.125, ratio=0.66),
    "r2": dict(altura=0.70, nudos=11, largo=0.12, ratio=0.62),
}


# ---- texturas de la hoja ---------------------------------------------------

def _srgb(hexa):
    h = hexa.lstrip("#")
    return np.array([int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)])


def generar_texturas(tam=512):
    ruta = os.path.join(SALIDA, "texturas")
    os.makedirs(ruta, exist_ok=True)
    u = (np.arange(tam) + 0.5) / tam
    U, V = np.meshgrid(u, u)               # filas = V (base -> punta), columnas = U
    d = np.abs(U - 0.5) * 2                # 0 en el nervio central, 1 en el borde
    central = np.exp(-(d / (0.030 * (1 - 0.75 * V) + 0.006)) ** 2)
    q = V * 7.5 - d * 2.8                  # nervaduras secundarias oblicuas
    sec = np.exp(-(((q % 1.0) - 0.5) / 0.075) ** 2) * (d > 0.05) * (1 - d ** 3)
    mot = ruido_suave((tam, tam), tam / 22, 3) * 0.5
    mot2 = ruido_suave((tam, tam), tam / 70, 4) * 0.5
    base, claro, nervio = _srgb("#215a1a"), _srgb("#3b7f25"), _srgb("#86b64d")
    t = np.clip(0.5 + 0.55 * mot + 0.25 * mot2, 0, 1)[..., None]
    alb = base * (1 - t) + claro * t
    vena = np.clip(0.75 * central + 0.40 * sec, 0, 1)[..., None]
    alb = alb * (1 - vena) + nervio * vena
    alb *= (1.0 - 0.12 * d[..., None] ** 2)            # borde apenas más oscuro
    alb = np.clip(alb, 0, 1)
    # Variante estresada: verde pálido, más amarillo y menos saturado, con borde y puntas amarillentas.
    base_e, claro_e, nervio_e, borde_e = _srgb("#86924a"), _srgb("#b6b866"), _srgb("#d6d58c"), _srgb("#c4b25e")
    te = np.clip(0.5 + 0.55 * mot + 0.25 * mot2, 0, 1)[..., None]
    alb_e = base_e * (1 - te) + claro_e * te
    alb_e = alb_e * (1 - vena * 0.8) + nervio_e * vena * 0.8
    amar = np.clip(d ** 2.2 * 0.75 + V ** 3 * 0.35, 0, 1)[..., None]
    alb_e = np.clip(alb_e * (1 - amar) + borde_e * amar, 0, 1)
    h = -(0.8 * central + 0.35 * sec) + 0.18 * mot2
    gy, gx = np.gradient(h * tam / 90.0)
    n = np.stack([-gx, -gy, np.ones_like(gx)], -1)
    n /= np.linalg.norm(n, axis=-1, keepdims=True)
    normal = n * 0.5 + 0.5

    def imagen(nombre, datos, espacio):
        img = bpy.data.images.new(nombre, tam, tam, alpha=False)
        # El espacio de color se fija ANTES de escribir los píxeles: cambiarlo después los borra.
        img.colorspace_settings.name = espacio
        rgba = np.concatenate([datos, np.ones((tam, tam, 1))], -1).astype(np.float32)
        img.pixels.foreach_set(rgba.ravel())
        img.filepath_raw = os.path.join(ruta, f"{nombre}.png")
        img.file_format = "PNG"
        img.save()
        return img

    return (imagen("soya_hoja_albedo", alb, "sRGB"), imagen("soya_hoja_normal", normal, "Non-Color"),
            imagen("soya_hoja_albedo_estres", alb_e, "sRGB"))


def materiales(albedo, normal, albedo_estres):
    # Hoja
    hoja = bpy.data.materials.new("MAT_Soya_Hoja")
    hoja.use_nodes = True
    nt = hoja.node_tree
    bsdf = nt.nodes["Principled BSDF"]
    tex = nodo(nt, "ShaderNodeTexImage", -600, 200); tex.image = albedo
    nm = nodo(nt, "ShaderNodeTexImage", -600, -150); nm.image = normal
    mapa = nodo(nt, "ShaderNodeNormalMap", -300, -150); entrada(mapa, "Strength", 1.0)
    enlazar(nt, tex.outputs["Color"], bsdf.inputs["Base Color"])
    enlazar(nt, nm.outputs["Color"], mapa.inputs["Color"])
    enlazar(nt, mapa.outputs["Normal"], bsdf.inputs["Normal"])
    entrada(bsdf, "Roughness", 0.48)
    entrada(bsdf, "Specular IOR Level", 0.18)
    entrada(bsdf, "Subsurface Weight", 0.22)
    entrada(bsdf, "Subsurface Radius", (0.12, 0.30, 0.04))
    entrada(bsdf, "Subsurface Scale", 0.006)
    entrada(bsdf, "Sheen Weight", 0.1)
    # Hoja de estado (solo en la escena de Blender): estresada fuera de la franja tratada, sana dentro.
    # Para la web, la mezcla la hace el sombreador con las dos texturas y la máscara de zona tratada.
    estado = hoja.copy()
    estado.name = "MAT_Soya_Hoja_Estado"
    nt2 = estado.node_tree
    sana = [n for n in nt2.nodes if n.bl_idname == "ShaderNodeTexImage" and n.image == albedo][0]
    est = nodo(nt2, "ShaderNodeTexImage", -600, 520); est.image = albedo_estres
    info = nodo(nt2, "ShaderNodeObjectInfo", -900, 700)
    tratado = mascara_tratada(nt2, info.outputs["Location"], -1200, 700)
    color = mezclar_color(nt2, est.outputs["Color"], sana.outputs["Color"], tratado, -300, 500)
    enlazar(nt2, color, nt2.nodes["Principled BSDF"].inputs["Base Color"])
    rug = nodo(nt2, "ShaderNodeMapRange", -300, 300)
    entrada(rug, "To Min", 0.66); entrada(rug, "To Max", 0.44)
    enlazar(nt2, tratado, rug.inputs["Value"])
    enlazar(nt2, rug.outputs["Result"], nt2.nodes["Principled BSDF"].inputs["Roughness"])
    # Tallo y pecíolo
    tallo = bpy.data.materials.new("MAT_Soya_Tallo")
    tallo.use_nodes = True
    b2 = tallo.node_tree.nodes["Principled BSDF"]
    b2.inputs["Base Color"].default_value = hex_a_rgba("#6f8a3a")
    entrada(b2, "Roughness", 0.55)
    entrada(b2, "Sheen Weight", 0.2)
    return tallo, hoja, estado


# ---- geometría -----------------------------------------------------------

def _rot(eje, a):
    c, s = np.cos(a), np.sin(a)
    if eje == "z":
        return np.array([[c, -s, 0], [s, c, 0], [0, 0, 1]])
    if eje == "x":
        return np.array([[1, 0, 0], [0, c, -s], [0, s, c]])
    return np.array([[c, 0, s], [0, 1, 0], [-s, 0, c]])


def _base(adelante, arriba=np.array([0.0, 0.0, 1.0])):
    f = adelante / (np.linalg.norm(adelante) + 1e-9)
    r = np.cross(f, arriba)
    if np.linalg.norm(r) < 1e-6:
        r = np.array([1.0, 0, 0])
    r /= np.linalg.norm(r)
    a = np.cross(r, f)
    return np.stack([r, f, a], axis=1)   # columnas: x=derecha, y=adelante, z=arriba


def folíolo(L, ratio, rng, nu=7, nv=12):
    v = np.linspace(0, 1, nv)
    u = np.linspace(-1, 1, nu)
    ancho = (v ** 0.62) * ((1 - v) ** 0.42)
    ancho = ancho / ancho.max() * (L * ratio / 2)
    ancho = np.maximum(ancho, 1e-4)
    U, Vv = np.meshgrid(u, v)
    X = U * ancho[:, None]
    Y = Vv * L
    doblez = rng.uniform(0.28, 0.5)
    caida = rng.uniform(0.9, 2.2)
    Z = np.abs(X) * doblez - caida * (Y ** 2) * 0.55
    Z += 0.0035 * np.sin(Vv * 16 + U * 2.5 + rng.uniform(0, 6)) * np.abs(U) ** 1.5   # borde ondulado
    V3 = np.stack([X, Y, Z], -1).reshape(-1, 3)
    idx = np.arange(nv * nu).reshape(nv, nu)
    F = np.stack([idx[:-1, :-1], idx[:-1, 1:], idx[1:, 1:], idx[1:, :-1]], -1).reshape(-1, 4)
    UV = np.stack([0.5 + 0.5 * U, Vv], -1).reshape(-1, 2)
    return V3, F, UV


def tubo(puntos, radios, lados=5):
    puntos = np.asarray(puntos)
    n = len(puntos)
    tang = np.gradient(puntos, axis=0)
    anillos = []
    for i in range(n):
        B = _base(tang[i])
        ang = np.linspace(0, 2 * np.pi, lados, endpoint=False)
        circ = np.stack([np.cos(ang) * radios[i], np.zeros(lados), np.sin(ang) * radios[i]], -1)
        anillos.append(puntos[i] + circ @ B.T)
    V3 = np.concatenate(anillos)
    F = []
    for i in range(n - 1):
        for j in range(lados):
            a, b = i * lados + j, i * lados + (j + 1) % lados
            F.append([a, b, b + lados, a + lados])
    return V3, np.array(F)


class Acumulador:
    def __init__(self):
        self.V, self.F, self.UV, self.M = [], [], [], []
        self.n = 0

    def agregar(self, V3, F, UV, mat):
        self.V.append(V3)
        self.F.append(F + self.n)
        self.UV.append(UV if UV is not None else np.zeros((len(V3), 2)))
        self.M.extend([mat] * len(F))
        self.n += len(V3)


def planta(rng, estadio="v6", nu=7, nv=12, lados=(6, 4)):
    """`nu`/`nv`: resolución de cada folíolo; `lados`: caras de tallo y de pecíolo (LOD0: 7x12, 6, 4)."""
    e = ESTADIOS[estadio]
    altura = e["altura"] * rng.uniform(0.88, 1.12)
    acc = Acumulador()
    inclina = rng.uniform(-0.05, 0.05, 2)
    s = np.linspace(0, 1, 9)
    tallo = np.stack([inclina[0] * s ** 2 * altura, inclina[1] * s ** 2 * altura, s * altura], -1)
    radios = np.linspace(0.0042, 0.0018, len(s))
    V3, F = tubo(tallo, radios, lados[0])
    acc.agregar(V3, F, None, 0)

    def punto_tallo(t):
        return np.array([np.interp(t, s, tallo[:, k]) for k in range(3)])

    def trifoliada(pos, yaw, largo_folio, largo_peciolo, elev):
        d0 = _rot("z", yaw) @ np.array([np.cos(elev), 0, np.sin(elev)])
        d0 = np.array([d0[0], d0[1], d0[2]])
        pts = []
        for k in np.linspace(0, 1, 5):
            pts.append(pos + d0 * largo_peciolo * k + np.array([0, 0, -1.0]) * (0.55 * largo_peciolo) * k ** 2)
        pts = np.array(pts)
        V3, F = tubo(pts, np.linspace(0.0016, 0.0011, 5), lados[1])
        acc.agregar(V3, F, None, 0)
        punta = pts[-1]
        tang = pts[-1] - pts[-2]
        frente = tang * np.array([1, 1, 0.25])
        B = _base(frente)
        for lado, (giro, escala, desvio) in enumerate([(0.0, 1.0, 0.0), (np.radians(68), 0.82, 0.012), (-np.radians(68), 0.82, 0.012)]):
            Lf = largo_folio * escala * rng.uniform(0.88, 1.1)
            Vl, Fl, UVl = folíolo(Lf, e["ratio"], rng, nu, nv)
            R = B @ _rot("z", giro) @ _rot("x", rng.uniform(-0.15, 0.12))
            Vl = (Vl @ R.T) + punta - (B[:, 1] * desvio if lado else 0)
            acc.agregar(Vl, Fl, UVl, 1)

    # Hojas unifoliadas basales (opuestas).
    for lado in (0, np.pi):
        yaw = lado + rng.uniform(-0.3, 0.3)
        pos = punto_tallo(0.14)
        d = np.array([np.cos(yaw), np.sin(yaw), 0.15])
        pts = np.array([pos + d * 0.03 * k for k in np.linspace(0, 1, 3)])
        Vp, Fp = tubo(pts, [0.002, 0.0014, 0.0012], lados[1])
        acc.agregar(Vp, Fp, None, 0)
        B = _base(np.array([np.cos(yaw), np.sin(yaw), -0.05]))
        Vl, Fl, UVl = folíolo(e["largo"] * 0.65, 0.78, rng, nu, nv)
        acc.agregar(Vl @ B.T + pts[-1], Fl, UVl, 1)

    # Nudos con hojas trifoliadas, en espiral (alternas), de abajo hacia arriba.
    for i in range(e["nudos"]):
        t = 0.24 + 0.74 * i / max(1, e["nudos"] - 1)
        yaw = np.radians(137.5) * i + rng.uniform(-0.25, 0.25)
        escala_hoja = 0.65 + 0.45 * np.sin(np.pi * (0.15 + 0.75 * t))     # las del medio, más grandes
        trifoliada(punto_tallo(t), yaw, e["largo"] * escala_hoja, rng.uniform(0.085, 0.13) * (1.1 - 0.4 * t), np.radians(rng.uniform(32, 58)))
    # Brote apical: hojas jóvenes erguidas y chicas.
    trifoliada(punto_tallo(1.0), rng.uniform(0, 6.28), e["largo"] * 0.45, 0.03, np.radians(70))

    return (np.concatenate(acc.V), np.concatenate(acc.F), np.concatenate(acc.UV), np.array(acc.M))


def malla_planta(nombre, V3, F, UV, M, mats, col=None):
    malla = bpy.data.meshes.new(nombre)
    malla.from_pydata(V3.tolist(), [], F.tolist())
    malla.update()
    for m in mats:
        malla.materials.append(m)
    malla.polygons.foreach_set("material_index", M.astype(np.int32))
    uv = malla.uv_layers.new(name="UVMapa")
    lazos = np.array([l.vertex_index for l in malla.loops], dtype=np.int32)
    uv.data.foreach_set("uv", UV[lazos].ravel())
    for p in malla.polygons:
        p.use_smooth = True
    if col is not None:
        obj = bpy.data.objects.new(nombre, malla)
        col.objects.link(obj)
        return obj
    return malla


def sembrar(col, variantes, region=((-8.0, 8.0), (-6.0, 15.0)), sep_planta=0.115, semilla=21, escala=1.0, excluir=None):
    rng = np.random.default_rng(semilla)
    n = 0
    k0, k1 = int(np.ceil(region[0][0] / PASO_SURCO)), int(np.floor(region[0][1] / PASO_SURCO))
    for k in range(k0, k1 + 1):
        y = region[1][0]
        while y < region[1][1]:
            y += sep_planta * rng.uniform(0.6, 1.4)
            desvio = 0.012 * np.sin(y * 0.9 + k * 1.7) + 0.006 * np.sin(y * 3.1 + k)
            x = k * PASO_SURCO - desvio + rng.normal(0, 0.012)
            if rng.uniform() < 0.03:          # falla de siembra: sin planta
                continue
            if excluir and excluir[0][0] <= x <= excluir[0][1] and excluir[1][0] <= y <= excluir[1][1]:
                continue
            perfil, _ = surcos(np.array(x), np.array(y), 0.3)
            z = float(relieve(x, y) + perfil)
            obj = bpy.data.objects.new(f"soya_{k}_{n}", variantes[rng.integers(len(variantes))])
            obj.location = (x, y, z - 0.004)
            obj.rotation_euler = (rng.normal(0, 0.05), rng.normal(0, 0.05), rng.uniform(0, 6.283))
            s = rng.uniform(0.85, 1.15) * escala
            obj.scale = (s, s, s * rng.uniform(0.92, 1.08))
            col.objects.link(obj)
            n += 1
    return n


def construir(estadio="v6", variantes=8, sembrar_campo=True, dosel=False):
    col = coleccion("02_Soya")
    albedo, normal, albedo_estres = generar_texturas()
    tallo, hoja, hoja_estado = materiales(albedo, normal, albedo_estres)
    rng = np.random.default_rng(5)
    mallas = [malla_planta(f"soya_{estadio}_var{i}", *planta(rng, estadio), [tallo, hoja_estado]) for i in range(variantes)]
    # LOD1 (plantas lejanas): misma semilla y mismo orden, así que la misma planta con menos resolución.
    rng1 = np.random.default_rng(5)
    mallas_lod1 = [malla_planta(f"soya_{estadio}_var{i}_lod1", *planta(rng1, estadio, nu=3, nv=5, lados=(4, 3)), [tallo, hoja_estado]) for i in range(variantes)]
    # Plantilla visible (la que se exporta como soybean.glb): variante 0 en el origen, aparte del campo.
    plantilla = bpy.data.objects.new(f"soya_{estadio}_plantilla", mallas[0])
    plantilla.location = (-14.0, 0.0, float(relieve(-14.0, 0.0)) + 0.075 - 0.004)
    col.objects.link(plantilla)
    # Zona cercana: plantas completas. Con `dosel`, una zona media más ancha y más rala (plantas
    # mayores) y, más allá, el material de cultivo cerrado del suelo lejano.
    cuenta = sembrar(col, mallas, region=((-10.0, 10.0), (-8.0, 24.0))) if sembrar_campo else 0
    if sembrar_campo and dosel:
        cuenta += sembrar(col, mallas, region=((-30.0, 30.0), (-8.0, 70.0)), sep_planta=0.3, semilla=22, escala=1.4,
                          excluir=((-10.0, 10.0), (-8.0, 24.0)))
    return {"mallas": mallas, "mallas_lod1": mallas_lod1, "hoja_sana": hoja, "albedo_estres": albedo_estres, "plantas": cuenta, "plantilla": plantilla}
