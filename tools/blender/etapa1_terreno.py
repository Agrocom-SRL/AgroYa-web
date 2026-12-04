"""Etapa 1: terreno agrícola con surcos y tierra rojiza (Santa Cruz, Bolivia).

- `terreno_detalle`: parche con geometría real de surcos (separación de hileras
  de 0,5 m, camellones y fondos de surco con variación por hilera).
- `terreno_lejano`: suelo grande y suave hasta el horizonte (el relieve es el
  mismo que el del parche; los surcos van en el sombreador).
- Material PBR `MAT_Tierra_Colorada` con humedad guiada por la profundidad del
  surco (atributo `humedad`), terrones y gravilla por relieve (bump).
"""
import numpy as np
import bpy
from lib.comun import (coleccion, malla_desde_arrays, nodo, entrada, enlazar,
                       rampa, hex_a_rgba, mascara_tratada, mezclar_color)

PASO_SURCO = 0.5        # m entre hileras
PARCHE = (36.0, 24.0)   # m (ancho X, fondo Y) con geometría de surcos
RESOLUCION = 0.04       # m por vértice en el parche
SEMILLA = 7


def relieve(x, y):
    """Ondulación suave del lote (decenas de cm en decenas de m)."""
    return (0.55 * np.sin(x * 0.019 + 1.3) * np.cos(y * 0.015 + 0.4)
            + 0.22 * np.sin(x * 0.057 + y * 0.043 + 2.0)
            + 0.06 * np.sin(x * 0.19 + y * 0.13))


def surcos(x, y, rng_fase):
    """Perfil de surcos: camellón ancho y fondo estrecho, con variación por hilera."""
    fila = np.floor(x / PASO_SURCO + 0.5)
    # La hilera ondula apenas a lo largo del surco, como la trazada de un tractor.
    desvio = 0.012 * np.sin(y * 0.9 + fila * 1.7) + 0.006 * np.sin(y * 3.1 + fila)
    u = (x + desvio) / PASO_SURCO
    onda = 0.5 + 0.5 * np.cos(2 * np.pi * u)           # 1 = camellón, 0 = fondo
    amplitud = 0.075 + 0.02 * np.sin(fila * 2.399 + rng_fase)
    perfil = np.power(onda, 0.7) * amplitud
    return perfil, onda


def ruido_suave(forma, escala_px, semilla):
    """Ruido aleatorio suavizado por FFT (gaussiano), normalizado a [-1, 1]."""
    rng = np.random.default_rng(semilla)
    base = rng.standard_normal(forma)
    fy = np.fft.fftfreq(forma[0])[:, None]
    fx = np.fft.fftfreq(forma[1])[None, :]
    filtro = np.exp(-(fx ** 2 + fy ** 2) * (2 * np.pi * escala_px) ** 2 / 2)
    r = np.real(np.fft.ifft2(np.fft.fft2(base) * filtro))
    return r / (np.abs(r).max() + 1e-9)


def _malla_grilla(nombre, ancho, fondo, paso, col, con_surcos):
    nx, ny = int(ancho / paso) + 1, int(fondo / paso) + 1
    xs = np.linspace(-ancho / 2, ancho / 2, nx)
    ys = np.linspace(-fondo / 2, fondo / 2, ny)
    X, Y = np.meshgrid(xs, ys)
    Z = relieve(X, Y)
    humedad = np.zeros_like(X)
    if con_surcos:
        perfil, onda = surcos(X, Y, 0.3)
        # Terrones: dos escalas de ruido real en la malla (~30 cm y ~8 cm).
        # Ruido "cresta" (1-|n|) para terrones angulosos, más fuertes en el camellón.
        cresta = lambda esc, sem: 1.0 - np.abs(ruido_suave(X.shape, esc / paso, sem))
        terron = 0.008 * (cresta(0.12, SEMILLA) - 0.5)
        Z = Z + perfil + terron
        humedad = np.clip((1.0 - onda) * 0.9 + 0.35 * (ruido_suave(X.shape, 0.5 / paso, SEMILLA + 2) * 0.5 + 0.5) * (1.0 - onda), 0, 1)
    vertices = np.column_stack([X.ravel(), Y.ravel(), Z.ravel()]).tolist()
    idx = np.arange(nx * ny).reshape(ny, nx)
    caras = np.column_stack([idx[:-1, :-1].ravel(), idx[:-1, 1:].ravel(),
                             idx[1:, 1:].ravel(), idx[1:, :-1].ravel()]).tolist()
    obj = malla_desde_arrays(nombre, vertices, caras, col)
    if not con_surcos:
        humedad = np.full_like(X, 0.45)  # tono medio: empalma con el parche sin banda clara
    atributo = obj.data.attributes.new("humedad", "FLOAT", "POINT")
    atributo.data.foreach_set("value", humedad.ravel().astype(np.float32))
    # UV en metros para texturas tileables.
    uv = obj.data.uv_layers.new(name="UVMapa")
    coords = np.array([(v.co.x, v.co.y) for v in obj.data.vertices], dtype=np.float32)
    lazo = np.array([l.vertex_index for l in obj.data.loops], dtype=np.int32)
    uv.data.foreach_set("uv", coords[lazo].ravel())
    return obj


def _plantilla_terron(rng, subdiv=1):
    """Terrón irregular: icosfera deformada y achatada por abajo. Devuelve (vértices, caras)."""
    import bmesh
    bm = bmesh.new()
    bmesh.ops.create_icosphere(bm, subdivisions=subdiv + 1, radius=1.0)
    for v in bm.verts:
        v.co *= rng.uniform(0.72, 1.25)
        v.co.x *= 1.0 + rng.uniform(-0.25, 0.35)
        v.co.y *= 1.0 + rng.uniform(-0.25, 0.35)
        v.co.z *= 0.62
        if v.co.z < -0.25:
            v.co.z = -0.25
    verts = [tuple(v.co) for v in bm.verts]
    idx = {v: i for i, v in enumerate(bm.verts)}
    caras = [[idx[v] for v in f.verts] for f in bm.faces]
    bm.free()
    return np.array(verts, dtype=np.float64), caras


def terrones(col, mat, region=((-10.0, 10.0), (-8.0, 14.0)), densidad=48.0):
    """Terrones sueltos (2-14 cm) sobre camellones y fondos de surco, en una sola malla."""
    rng = np.random.default_rng(SEMILLA + 10)
    plantillas = [_plantilla_terron(rng) for _ in range(5)]
    area = (region[0][1] - region[0][0]) * (region[1][1] - region[1][0])
    n = int(area * densidad)
    x = rng.uniform(*region[0], n)
    y = rng.uniform(*region[1], n)
    perfil, onda = surcos(x, y, 0.3)
    # Más terrones en el camellón (onda alta) que en el fondo del surco.
    conservar = rng.uniform(0, 1, n) < (0.25 + 0.75 * onda)
    x, y, perfil = x[conservar], y[conservar], perfil[conservar]
    n = len(x)
    z = relieve(x, y) + perfil
    # Tamaño log-normal: mediana ~4,5 cm, de 1,5 a 14 cm.
    radio = np.clip(rng.lognormal(np.log(0.028), 0.55, n), 0.010, 0.085)
    yaw = rng.uniform(0, 2 * np.pi, n)
    tipo = rng.integers(0, len(plantillas), n)
    todos_v, todas_f, base = [], [], 0
    for t, (vt, ft) in enumerate(plantillas):
        sel = np.nonzero(tipo == t)[0]
        if len(sel) == 0:
            continue
        c, s_ = np.cos(yaw[sel]), np.sin(yaw[sel])
        vx = vt[None, :, 0] * c[:, None] - vt[None, :, 1] * s_[:, None]
        vy = vt[None, :, 0] * s_[:, None] + vt[None, :, 1] * c[:, None]
        vz = np.broadcast_to(vt[None, :, 2], vx.shape)
        r = radio[sel][:, None]
        P = np.stack([x[sel][:, None] + vx * r, y[sel][:, None] + vy * r, z[sel][:, None] + vz * r - 0.2 * r], axis=-1)
        todos_v.append(P.reshape(-1, 3))
        nv = len(vt)
        off = base + np.arange(len(sel))[:, None, None] * nv
        F = np.array(ft)[None, :, :] + off
        todas_f.append(F.reshape(-1, len(ft[0])))
        base += len(sel) * nv
    V = np.concatenate(todos_v).tolist()
    F = np.concatenate(todas_f).tolist()
    obj = malla_desde_arrays("terrones_sueltos", V, F, col)
    atributo = obj.data.attributes.new("humedad", "FLOAT", "POINT")
    atributo.data.foreach_set("value", np.zeros(len(V), dtype=np.float32))
    obj.data.materials.append(mat)
    return obj


def material_tierra():
    mat = bpy.data.materials.new("MAT_Tierra_Colorada")
    mat.use_nodes = True
    nt = mat.node_tree
    nt.nodes.clear()
    salida = nodo(nt, "ShaderNodeOutputMaterial", 1400, 0)
    bsdf = nodo(nt, "ShaderNodeBsdfPrincipled", 1100, 0)
    enlazar(nt, bsdf.outputs["BSDF"], salida.inputs["Surface"])

    coord = nodo(nt, "ShaderNodeTexCoord", -1200, 0)
    humedad = nodo(nt, "ShaderNodeAttribute", -1200, -300, attribute_name="humedad")

    # Manchas grandes de tono (la tierra colorada nunca es pareja).
    ruido_gran = nodo(nt, "ShaderNodeTexNoise", -900, 300, noise_dimensions="3D")
    entrada(ruido_gran, "Scale", 0.22); entrada(ruido_gran, "Detail", 4.0); entrada(ruido_gran, "Roughness", 0.6)
    enlazar(nt, coord.outputs["Object"], ruido_gran.inputs["Vector"])
    # Variación media (terrones secos y claros).
    ruido_med = nodo(nt, "ShaderNodeTexNoise", -900, 80, noise_dimensions="3D")
    entrada(ruido_med, "Scale", 9.0); entrada(ruido_med, "Detail", 8.0); entrada(ruido_med, "Roughness", 0.62)
    enlazar(nt, coord.outputs["Object"], ruido_med.inputs["Vector"])

    seco_claro = hex_a_rgba("#6a2a18")
    seco_base = hex_a_rgba("#47201a")
    humedo = hex_a_rgba("#1f0b07")
    r_tono = rampa(nt, [(0.30, seco_base), (0.75, seco_claro)], -600, 300)
    enlazar(nt, ruido_gran.outputs["Fac"], r_tono.inputs["Fac"])

    mezcla_med = nodo(nt, "ShaderNodeMix", -350, 250, data_type="RGBA", blend_type="MULTIPLY")
    entrada(mezcla_med, "Factor", 0.55)
    enlazar(nt, r_tono.outputs["Color"], mezcla_med.inputs["A"])
    r_med = rampa(nt, [(0.35, (0.75, 0.75, 0.75, 1)), (0.7, (1.15, 1.15, 1.15, 1))], -600, 60)
    enlazar(nt, ruido_med.outputs["Fac"], r_med.inputs["Fac"])
    enlazar(nt, r_med.outputs["Color"], mezcla_med.inputs["B"])

    # Humedad: el fondo del surco y la sombra del camellón se ven oscuros y mojados.
    f_hum = nodo(nt, "ShaderNodeMapRange", -600, -250)
    f_hum.clamp = True
    entrada(f_hum, "From Min", 0.15); entrada(f_hum, "From Max", 0.95)
    enlazar(nt, humedad.outputs["Fac"], f_hum.inputs["Value"])
    color_final = nodo(nt, "ShaderNodeMix", 0, 150, data_type="RGBA", blend_type="MIX")
    enlazar(nt, f_hum.outputs["Result"], color_final.inputs["Factor"])
    enlazar(nt, mezcla_med.outputs["Result"], color_final.inputs["A"])
    entrada(color_final, "B", humedo)
    # Estado del cultivo: seca y polvorienta fuera de la franja tratada, húmeda y oscura dentro.
    geo = nodo(nt, "ShaderNodeNewGeometry", -1200, -520)
    tratado = mascara_tratada(nt, geo.outputs["Position"], -1000, -560)
    sec = nodo(nt, "ShaderNodeMath", 0, -380, operation="SUBTRACT"); sec.inputs[0].default_value = 1.0
    enlazar(nt, tratado, sec.inputs[1])
    sec_f = nodo(nt, "ShaderNodeMath", 150, -380, operation="MULTIPLY"); sec_f.inputs[1].default_value = 0.72
    enlazar(nt, sec.outputs[0], sec_f.inputs[0])
    polvo = mezclar_color(nt, color_final.outputs["Result"], hex_a_rgba("#b88055"), sec_f.outputs[0], 300, 120)
    moj_f = nodo(nt, "ShaderNodeMath", 150, -520, operation="MULTIPLY"); moj_f.inputs[1].default_value = 0.45
    enlazar(nt, tratado, moj_f.inputs[0])
    mojado = mezclar_color(nt, polvo, humedo, moj_f.outputs[0], 500, 120)
    enlazar(nt, mojado, bsdf.inputs["Base Color"])

    # Rugosidad: seca ~0,92; húmeda ~0,62.
    rug = nodo(nt, "ShaderNodeMapRange", 300, -150)
    entrada(rug, "From Min", 0.0); entrada(rug, "From Max", 1.0)
    entrada(rug, "To Min", 1.0); entrada(rug, "To Max", 0.78)
    enlazar(nt, f_hum.outputs["Result"], rug.inputs["Value"])
    rug_estado = nodo(nt, "ShaderNodeMix", 520, -180, data_type="FLOAT")
    enlazar(nt, tratado, rug_estado.inputs[0])
    rug_estado.inputs[2].default_value = 1.0      # seca: mate
    enlazar(nt, rug.outputs["Result"], rug_estado.inputs[3])
    enlazar(nt, rug_estado.outputs[0], bsdf.inputs["Roughness"])
    entrada(bsdf, "Specular IOR Level", 0.03)

    # Relieve fino: terrones (ruido) + gravilla (Voronoi).
    ruido_terron = nodo(nt, "ShaderNodeTexNoise", -900, -520, noise_dimensions="3D")
    entrada(ruido_terron, "Scale", 38.0); entrada(ruido_terron, "Detail", 12.0); entrada(ruido_terron, "Roughness", 0.7)
    enlazar(nt, coord.outputs["Object"], ruido_terron.inputs["Vector"])
    voronoi = nodo(nt, "ShaderNodeTexVoronoi", -900, -780, voronoi_dimensions="3D", feature="DISTANCE_TO_EDGE")
    entrada(voronoi, "Scale", 45.0)
    enlazar(nt, coord.outputs["Object"], voronoi.inputs["Vector"])
    suma = nodo(nt, "ShaderNodeMath", -600, -620, operation="ADD")
    enlazar(nt, ruido_terron.outputs["Fac"], suma.inputs[0])
    inv = nodo(nt, "ShaderNodeMath", -600, -820, operation="SUBTRACT")
    inv.inputs[0].default_value = 1.0
    enlazar(nt, voronoi.outputs["Distance"], inv.inputs[1])
    mult = nodo(nt, "ShaderNodeMath", -400, -820, operation="MULTIPLY")
    enlazar(nt, inv.outputs["Value"], mult.inputs[0]); mult.inputs[1].default_value = 0.35
    enlazar(nt, mult.outputs["Value"], suma.inputs[1])
    bump = nodo(nt, "ShaderNodeBump", 700, -500)
    entrada(bump, "Strength", 1.0); entrada(bump, "Distance", 0.05)
    enlazar(nt, suma.outputs["Value"], bump.inputs["Height"])
    enlazar(nt, bump.outputs["Normal"], bsdf.inputs["Normal"])
    return mat


def construir():
    col = coleccion("01_Terreno")
    mat = material_tierra()

    detalle = _malla_grilla("terreno_detalle", PARCHE[0], PARCHE[1], RESOLUCION, col, True)
    detalle.data.materials.append(mat)

    # Suelo lejano: mismo relieve, sin surcos de geometría, hasta el horizonte.
    lejano = _malla_grilla("terreno_lejano", 1400.0, 1400.0, 3.5, col, False)
    lejano.data.materials.append(mat)
    # Hueco: el lejano se hunde bajo el parche para evitar z-fighting.
    for v in lejano.data.vertices:
        if abs(v.co.x) < PARCHE[0] / 2 + 3 and abs(v.co.y) < PARCHE[1] / 2 + 3:
            v.co.z -= 0.35
    sueltos = terrones(col, mat)
    return {"detalle": detalle, "lejano": lejano, "terrones": sueltos}
