import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:peaje_movil/servicios/api.dart';
import 'package:peaje_movil/widgets/resultado_paso.dart';

void main() {
  testWidgets('ResultadoPaso muestra placa, categoría, ejes, pasajeros, tarifa y estado', (tester) async {
    await tester.pumpWidget(const MaterialApp(
      home: Scaffold(
        body: ResultadoPaso(datos: {
          'registrado': true,
          'paso': {
            'placa': '2481KLM',
            'categoria': 'camion',
            'ejes': 3,
            'pasajeros': 2,
            'monto_bs': 30.0,
            'estado_paso': 'evasion',
          },
          'inferencia': {'ejes': 3, 'vista_vehiculo': 'lateral'},
          'alerta': {'mensaje': 'Placa 2481KLM identificada pero NO registrada: posible evasión.'},
        }),
      ),
    ));
    expect(find.text('2481KLM'), findsOneWidget);
    expect(find.text('Camión'), findsOneWidget);
    expect(find.text('3 ejes'), findsOneWidget);
    expect(find.text('2 pasajeros'), findsOneWidget);
    expect(find.text('Bs 30.00'), findsOneWidget);
    expect(find.text('Posible evasión'), findsOneWidget);
    expect(find.textContaining('posible evasión'), findsOneWidget);
  });

  test('ApiExcepcion 403 se reconoce como acceso denegado', () {
    final e = ApiExcepcion('Acceso denegado: cuenta no autorizada', estado: 403);
    expect(e.accesoDenegado, isTrue);
    expect(e.noAutenticado, isFalse);
  });
}
