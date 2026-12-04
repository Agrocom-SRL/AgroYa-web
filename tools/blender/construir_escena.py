"""Construye la escena de AgroYa por etapas y la guarda en scene_agroya.blend.

Uso (desde la raíz del repositorio):
    /Applications/Blender.app/Contents/MacOS/Blender -b --factory-startup \
        -P tools/blender/construir_escena.py -- --etapa 1 [--render] [--ancho 960 --alto 540 --muestras 48]
"""
import os, sys, argparse, importlib
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy
from lib import comun


def argumentos():
    resto = sys.argv[sys.argv.index("--") + 1:] if "--" in sys.argv else []
    p = argparse.ArgumentParser()
    p.add_argument("--etapa", type=int, default=1)
    p.add_argument("--render", action="store_true")
    p.add_argument("--ancho", type=int, default=960)
    p.add_argument("--alto", type=int, default=540)
    p.add_argument("--muestras", type=int, default=48)
    p.add_argument("--nombre", default=None)
    p.add_argument("--cam", default="general")
    p.add_argument("--sin-campo", action="store_true")
    p.add_argument("--exportar", action="store_true")
    p.add_argument("--exportar-recursos", action="store_true")
    p.add_argument("--sin-bruma", action="store_true")
    p.add_argument("--sin-rocio", action="store_true")
    p.add_argument("--exposicion", type=float, default=-1.2)
    p.add_argument("--look", default="AgX - Medium High Contrast")
    p.add_argument("--sol-rot", type=float, default=35.0)
    p.add_argument("--sol-elev", type=float, default=7.0)
    return p.parse_args(resto)


def main():
    a = argumentos()
    comun.limpiar_escena()
    ambiente = importlib.import_module("ambiente")
    ctx = {}
    for n in range(1, a.etapa + 1):
        modulo = {1: "etapa1_terreno", 2: "etapa2_soya", 3: "etapa3_dron", 4: "etapa4_atmosfera"}.get(n)
        if modulo:
            mod = importlib.import_module(modulo)
            if n == 2:
                ctx[modulo] = mod.construir(sembrar_campo=not a.sin_campo, dosel=a.etapa >= 4)
            elif n == 4:
                ctx[modulo] = mod.construir(lejano=ctx["etapa1_terreno"]["lejano"], con_bruma=not a.sin_bruma, con_rocio=not a.sin_rocio)
            else:
                ctx[modulo] = mod.construir()
            if n == 3:
                import etapa1_terreno as t1
                z0 = float(t1.relieve(-2.0, 6.0)) + 0.08 + (2.6 if a.etapa >= 4 else 1.9)
                mod.posicionar(ctx[modulo]["raiz"], -2.0, 6.0, z0, 55.0, 4.0)
                if a.exportar:
                    mod.exportar_dron(ctx[modulo]["raiz"], os.path.join(comun.SALIDA, "drone.glb"))
                    print("EXPORTADO drone.glb")
    if a.exportar_recursos:
        import etapa5_exportar as ex
        print("EXPORTADO", ex.exportar_soya(ctx["etapa2_soya"]["mallas"] + ctx["etapa2_soya"]["mallas_lod1"], hoja_sana=ctx["etapa2_soya"]["hoja_sana"]))
        print("EXPORTADO", ex.exportar_terreno())
        print("EXPORTADO", ex.exportar_estado_cultivo())
    ctx["camara"] = ambiente.construir(etapa=a.etapa, sol_rot=a.sol_rot, sol_elev=a.sol_elev)
    ruta_blend = os.path.join(comun.SALIDA, "scene_agroya.blend")
    bpy.ops.wm.save_as_mainfile(filepath=ruta_blend)
    print("GUARDADO", ruta_blend)
    if a.render:
        nombre = a.nombre or f"etapa{a.etapa}.png"
        comun.render_cycles(os.path.join(comun.SALIDA, nombre), a.ancho, a.alto, a.muestras, ctx["camara"][a.cam], a.exposicion, a.look)
        print("RENDER", nombre)


main()
