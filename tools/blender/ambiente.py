"""Mundo (cielo de amanecer), cámara y, más adelante, bruma. Colección `00_Ambiente`."""
import math
import bpy
from mathutils import Vector
from lib.comun import coleccion, nodo, entrada, enlazar
import etapa1_terreno as t1


def sobre_suelo(p):
    """Eleva un punto (x, y, altura) para que `altura` se mida desde el suelo."""
    x, y, h = p
    return (x, y, float(t1.relieve(x, y)) + 0.08 + h)



def cielo(elevacion_deg=7.0, rotacion_deg=0.0):
    mundo = bpy.data.worlds.new("MUNDO_Amanecer")
    bpy.context.scene.world = mundo
    mundo.use_nodes = True
    nt = mundo.node_tree
    nt.nodes.clear()
    salida = nodo(nt, "ShaderNodeOutputWorld", 400, 0)
    fondo = nodo(nt, "ShaderNodeBackground", 200, 0)
    sky = nodo(nt, "ShaderNodeTexSky", 0, 0, sky_type="NISHITA")
    sky.sun_elevation = math.radians(elevacion_deg)
    sky.sun_rotation = math.radians(rotacion_deg)
    sky.sun_size = math.radians(1.2)
    sky.sun_intensity = 1.0
    sky.air_density = 1.3
    sky.dust_density = 5.0
    sky.ozone_density = 1.0
    enlazar(nt, sky.outputs["Color"], fondo.inputs["Color"])
    entrada(fondo, "Strength", 1.0)
    enlazar(nt, fondo.outputs["Background"], salida.inputs["Surface"])
    print("SOL_DIRECCION", tuple(round(c, 3) for c in sky.sun_direction))
    return sky


def camara_baja(col, nombre="CAM_Suelo", pos=(0.0, -10.0, 1.7), mira=(0.0, 20.0, 1.0), focal=32.0):
    datos = bpy.data.cameras.new(nombre)
    datos.lens = focal
    datos.sensor_width = 36.0
    datos.dof.use_dof = False
    datos.clip_end = 3000.0
    cam = bpy.data.objects.new(nombre, datos)
    col.objects.link(cam)
    pos, mira = sobre_suelo(pos), sobre_suelo(mira)
    cam.location = pos
    direccion = Vector(mira) - Vector(pos)
    cam.rotation_euler = direccion.to_track_quat("-Z", "Y").to_euler()
    return cam


def construir(etapa=1, sol_rot=35.0, sol_elev=7.0):
    col = coleccion("00_Ambiente")
    cielo(sol_elev, sol_rot)
    cams = {
        "general": camara_baja(col),
        "planta": camara_baja(col, "CAM_Planta", pos=(-13.45, -0.95, 0.26), mira=(-14.0, 0.0, 0.2), focal=45.0),
        "dron": camara_baja(col, "CAM_Dron", pos=(0.9, 1.6, 0.9), mira=(-2.0, 6.0, 2.0), focal=36.0),
        "hero": camara_baja(col, "CAM_Hero", pos=(1.7, 0.4, 1.05), mira=(-2.0, 6.0, 1.8), focal=32.0),
        "contraste": camara_baja(col, "CAM_Contraste", pos=(7.5, -1.0, 2.6), mira=(-2.0, 16.0, 0.3), focal=30.0),
        "cerca": camara_baja(col, "CAM_Suelo_Cerca", pos=(1.2, -3.0, 0.45), mira=(0.0, 4.0, 0.0), focal=40.0),
    }
    return cams
