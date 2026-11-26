"""Pruebas de la lógica pura (sin GPU ni pesos): normalización boliviana y conteo de ejes.

Ejecutar:  python -m unittest discover -s tests -v   (desde la carpeta inferencia/)
"""
import sys
import unittest
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

from peaje.m1_placas import normalizar_placa  # noqa: E402
from peaje.m3_ejes import analizar_ejes, limpiar_llantas  # noqa: E402


def llanta(cx, cy, r, ancho=None, conf=0.9):
    ancho = ancho if ancho is not None else r
    kps = np.array([[cx, cy, conf], [cx, cy + r, conf], [cx, cy - r, conf],
                    [cx - ancho, cy, conf], [cx + ancho, cy, conf]], dtype=float)
    return {"conf": conf, "box": [cx - ancho, cy - r, cx + ancho, cy + r], "kps": kps}


class PruebasPlaca(unittest.TestCase):
    def test_formato_valido(self):
        self.assertEqual(normalizar_placa("2481-KLM"), ("2481KLM", True))
        self.assertEqual(normalizar_placa("503 XKE"), ("503XKE", True))

    def test_correccion_posicional(self):
        self.assertEqual(normalizar_placa("57O5KUE"), ("5705KUE", True))      # O -> 0 en la parte numérica
        self.assertEqual(normalizar_placa("5585IYY"), ("5585IYY", True))
        self.assertEqual(normalizar_placa("2874A8G"), ("2874ABG", True))      # 8 -> B en la parte de letras

    def test_texto_con_ruido(self):
        self.assertEqual(normalizar_placa("BOLIVIA4047CKE"), ("4047CKE", True))

    def test_invalido(self):
        texto, valido = normalizar_placa("ABC")
        self.assertFalse(valido)


class PruebasEjes(unittest.TestCase):
    def test_camion_tres_ejes_lateral(self):
        ls = [llanta(170, 500, 45), llanta(270, 500, 45), llanta(680, 500, 45)]
        ejes, vista, _, cercanas = analizar_ejes([40, 120, 800, 560], ls)
        self.assertEqual(ejes, 3)
        self.assertEqual(vista, "lateral")
        self.assertEqual(len(cercanas), 3)

    def test_ruedas_dobles_un_eje(self):
        ls = [llanta(170, 500, 45), llanta(200, 500, 45), llanta(600, 500, 45)]
        ejes, _, _, _ = analizar_ejes([40, 120, 800, 560], ls)
        self.assertEqual(ejes, 2)

    def test_frontal_no_determinable(self):
        ls = [llanta(200, 500, 40, ancho=10), llanta(500, 502, 40, ancho=10)]
        ejes, vista, _, _ = analizar_ejes([150, 200, 560, 560], ls)
        self.assertIsNone(ejes)
        self.assertEqual(vista, "frontal/posterior")

    def test_sin_llantas(self):
        ejes, vista, _, _ = analizar_ejes([0, 0, 10, 10], [])
        self.assertIsNone(ejes)

    def test_minimo_dos_ejes(self):
        ejes, _, nota, _ = analizar_ejes([0, 0, 800, 400], [llanta(300, 350, 40)])
        self.assertEqual(ejes, 2)
        self.assertIn("Mínimo", nota)

    def test_limpiar_aro_contenido(self):
        grande = llanta(300, 300, 50)
        aro = llanta(300, 300, 25)
        self.assertEqual(len(limpiar_llantas([grande, aro])), 1)


if __name__ == "__main__":
    unittest.main()
