import 'package:material_ui/material_ui.dart';

import '../config.dart';
import '../servicios/api.dart';
import '../servicios/auth.dart';
import 'ajustes.dart';
import 'inicio.dart';

class LoginPantalla extends StatefulWidget {
  const LoginPantalla({super.key});

  @override
  State<LoginPantalla> createState() => _LoginPantallaState();
}

class _LoginPantallaState extends State<LoginPantalla> {
  bool _cargando = false;
  String? _error;
  bool _denegado = false;

  Future<void> _ingresar() async {
    setState(() {
      _cargando = true;
      _error = null;
      _denegado = false;
    });
    try {
      await AuthServicio.instancia.iniciarSesion();
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => const InicioPantalla()));
    } on ApiExcepcion catch (e) {
      setState(() {
        _denegado = e.accesoDenegado;
        _error = e.accesoDenegado ? 'Acceso denegado: cuenta no autorizada' : e.mensaje;
      });
    } catch (e) {
      setState(() => _error = 'No se pudo iniciar sesión con Google: $e');
    } finally {
      if (mounted) setState(() => _cargando = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(colors: [Color(0xFF1C4D85), Color(0xFF0F2A4A), Color(0xFF071425)],
              begin: Alignment.topLeft, end: Alignment.bottomRight),
        ),
        child: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: Card(
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
                child: Padding(
                  padding: const EdgeInsets.all(28),
                  child: Column(mainAxisSize: MainAxisSize.min, children: [
                    const Icon(Icons.toll, size: 64, color: Color(0xFFF2B705)),
                    const SizedBox(height: 8),
                    Text('Control de Peaje IA', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold)),
                    const SizedBox(height: 4),
                    const Text('Placas bolivianas · categoría · ejes · pasajeros', textAlign: TextAlign.center),
                    const SizedBox(height: 24),
                    if (_error != null)
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(12),
                        margin: const EdgeInsets.only(bottom: 16),
                        decoration: BoxDecoration(
                          color: _denegado ? Colors.red.shade50 : Colors.orange.shade50,
                          border: Border.all(color: _denegado ? Colors.red : Colors.orange),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Row(children: [
                          Icon(_denegado ? Icons.gpp_bad : Icons.warning_amber, color: _denegado ? Colors.red : Colors.orange, size: 32),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                              Text(_error!, style: TextStyle(fontWeight: FontWeight.bold, color: _denegado ? Colors.red.shade800 : null)),
                              if (_denegado)
                                const Text('Su cuenta de Google no está en la lista blanca o fue desactivada.', style: TextStyle(fontSize: 12)),
                            ]),
                          ),
                        ]),
                      ),
                    SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: FilledButton.icon(
                        onPressed: _cargando ? null : _ingresar,
                        icon: _cargando
                            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                            : const Icon(Icons.login),
                        label: const Text('Iniciar sesión con Google', style: TextStyle(fontSize: 16)),
                      ),
                    ),
                    const SizedBox(height: 16),
                    Text('Servidor: ${Config.apiBaseUrl}', style: const TextStyle(fontSize: 11, color: Colors.grey), textAlign: TextAlign.center),
                    TextButton.icon(
                      onPressed: () async {
                        await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const AjustesPantalla()));
                        setState(() {});
                      },
                      icon: const Icon(Icons.settings, size: 18),
                      label: const Text('Ajustes rápidos (URL del servidor)'),
                    ),
                  ]),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
