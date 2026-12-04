"""Sonda: confirma que Cycles (CPU) y el denoiser funcionan y mide un render mínimo."""
import bpy, time, sys, os
bpy.ops.wm.read_factory_settings(use_empty=False)
sc = bpy.context.scene
sc.render.engine = 'CYCLES'
sc.cycles.device = 'CPU'
sc.cycles.samples = 16
sc.cycles.use_denoising = True
try:
    sc.cycles.denoiser = 'OPENIMAGEDENOISE'
except Exception as e:
    print("DENOISER_ERR", e)
sc.render.resolution_x, sc.render.resolution_y = 480, 270
sc.render.filepath = os.path.join(os.path.dirname(os.path.abspath(__file__)), "salida", "sonda.png")
t = time.time()
bpy.ops.render.render(write_still=True)
print("CYCLES_OK segundos=%.1f" % (time.time() - t), "engine=", sc.render.engine)
