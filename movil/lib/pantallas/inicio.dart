import 'package:material_ui/material_ui.dart';

import '../servicios/auth.dart';
import 'ajustes.dart';
import 'caseta.dart';
import 'consulta.dart';
import 'login.dart';

class InicioPantalla extends StatefulWidget {
  const InicioPantalla({super.key});

  @override
  State<InicioPantalla> createState() => _InicioPantallaState();
}

class _InicioPantallaState extends State<InicioPantalla> {
  int _indice = 0;

  Future<void> _salir() async {
    await AuthServicio.instancia.cerrarSesion();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(MaterialPageRoute(builder: (_) => const LoginPantalla()), (_) => false);
  }

  /// Si el token fue revocado o la cuenta desactivada, la API responde 401/403 y se vuelve al login.
  void _sesionInvalida(String mensaje) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje), backgroundColor: Colors.red));
    _salir();
  }

  @override
  Widget build(BuildContext context) {
    final usuario = AuthServicio.instancia.usuario ?? {};
    final paginas = [
      CasetaPantalla(alSesionInvalida: _sesionInvalida),
      ConsultaPantalla(alSesionInvalida: _sesionInvalida),
    ];
    return Scaffold(
      appBar: AppBar(
        title: Text(_indice == 0 ? 'Modo Caseta' : 'Modo Consulta'),
        actions: [
          IconButton(
            tooltip: 'Ajustes',
            icon: const Icon(Icons.settings),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const AjustesPantalla())),
          ),
          PopupMenuButton<String>(
            icon: const Icon(Icons.account_circle),
            itemBuilder: (_) => [
              PopupMenuItem(enabled: false, child: Text('${usuario['email'] ?? ''}\nRol: ${usuario['rol'] ?? ''}')),
              const PopupMenuItem(value: 'salir', child: Text('Cerrar sesión')),
            ],
            onSelected: (v) => v == 'salir' ? _salir() : null,
          ),
        ],
      ),
      body: IndexedStack(index: _indice, children: paginas),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _indice,
        onDestinationSelected: (i) => setState(() => _indice = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.videocam), label: 'Caseta'),
          NavigationDestination(icon: Icon(Icons.chat), label: 'Consulta'),
        ],
      ),
    );
  }
}
