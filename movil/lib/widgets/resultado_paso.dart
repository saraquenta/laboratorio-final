import 'package:material_ui/material_ui.dart';

const _categorias = {'moto': 'Moto', 'auto': 'Auto', 'minibus': 'Minibús', 'bus': 'Bus', 'camion': 'Camión'};
const _estados = {
  'autorizado': ('Autorizado', Colors.green, Icons.check_circle),
  'sin_saldo': ('Sin saldo', Colors.red, Icons.account_balance_wallet),
  'evasion': ('Posible evasión', Colors.red, Icons.report),
  'placa_ilegible': ('Placa ilegible', Colors.orange, Icons.help),
};

/// Tarjeta con placa, categoría, ejes, pasajeros, tarifa (Bs) y estado del paso.
class ResultadoPaso extends StatelessWidget {
  const ResultadoPaso({super.key, required this.datos});

  final Map<String, dynamic> datos;

  @override
  Widget build(BuildContext context) {
    final paso = datos['paso'] as Map<String, dynamic>?;
    final inferencia = (datos['inferencia'] as Map<String, dynamic>?) ?? {};
    if (paso == null) {
      final placa = (inferencia['placa'] as Map?)?['texto'];
      return Card(
        color: Colors.white.withValues(alpha: 0.92),
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Text('${datos['motivo'] ?? 'Procesando…'}${placa != null ? '  (lectura: $placa)' : ''}'),
        ),
      );
    }
    final estado = _estados[paso['estado_paso']] ?? (paso['estado_paso']?.toString() ?? '-', Colors.grey, Icons.info);
    final monto = (paso['monto_bs'] as num?)?.toDouble() ?? 0;
    final alerta = datos['alerta'] as Map<String, dynamic>?;
    return Card(
      color: Colors.white.withValues(alpha: 0.95),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: estado.$2, width: 2)),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
          Row(children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
              decoration: BoxDecoration(border: Border.all(color: const Color(0xFF1D3C6E), width: 2), borderRadius: BorderRadius.circular(6)),
              child: Text(paso['placa']?.toString() ?? 'SIN PLACA',
                  style: const TextStyle(fontFamily: 'monospace', fontSize: 22, fontWeight: FontWeight.bold, letterSpacing: 1.5)),
            ),
            const Spacer(),
            Icon(estado.$3, color: estado.$2),
            const SizedBox(width: 4),
            Text(estado.$1, style: TextStyle(color: estado.$2, fontWeight: FontWeight.bold)),
          ]),
          const SizedBox(height: 8),
          Wrap(spacing: 14, runSpacing: 4, children: [
            _dato(Icons.directions_car, _categorias[paso['categoria']] ?? '${paso['categoria'] ?? '-'}'),
            _dato(Icons.tire_repair, '${paso['ejes'] ?? 'N/D'} ejes${inferencia['ejes'] == null ? ' (vista ${inferencia['vista_vehiculo'] ?? '-'})' : ''}'),
            _dato(Icons.people, '${paso['pasajeros'] ?? 0} pasajeros'),
            _dato(Icons.payments, 'Bs ${monto.toStringAsFixed(2)}', negrita: true),
          ]),
          if (datos['duplicado'] == true)
            const Padding(padding: EdgeInsets.only(top: 6), child: Text('Ya registrado hace instantes (no se cobra dos veces).', style: TextStyle(fontSize: 12))),
          if (alerta != null)
            Container(
              margin: const EdgeInsets.only(top: 8),
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(color: Colors.red.shade50, borderRadius: BorderRadius.circular(8)),
              child: Row(children: [
                const Icon(Icons.notifications_active, color: Colors.red),
                const SizedBox(width: 6),
                Expanded(child: Text(alerta['mensaje']?.toString() ?? '', style: const TextStyle(fontSize: 12))),
              ]),
            ),
          if (datos['motivo_ultimo_frame'] != null)
            Padding(padding: const EdgeInsets.only(top: 4), child: Text('${datos['motivo_ultimo_frame']}', style: const TextStyle(fontSize: 11, color: Colors.grey))),
        ]),
      ),
    );
  }

  Widget _dato(IconData icono, String texto, {bool negrita = false}) => Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icono, size: 16, color: Colors.blueGrey),
        const SizedBox(width: 4),
        Text(texto, style: TextStyle(fontWeight: negrita ? FontWeight.bold : FontWeight.normal)),
      ]);
}
