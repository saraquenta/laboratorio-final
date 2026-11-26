import 'package:material_ui/material_ui.dart';

import '../config.dart';
import '../servicios/api.dart';

/// Ajustes rápidos: URL HTTPS de Render editable sin recompilar.
class AjustesPantalla extends StatefulWidget {
  const AjustesPantalla({super.key});

  @override
  State<AjustesPantalla> createState() => _AjustesPantallaState();
}

class _AjustesPantallaState extends State<AjustesPantalla> {
  late final TextEditingController _url = TextEditingController(text: Config.apiBaseUrl);
  String? _resultado;
  bool _probando = false;

  Future<void> _probar() async {
    setState(() {
      _probando = true;
      _resultado = null;
    });
    final ok = await Api.instancia.probarServidor(_url.text.trim());
    setState(() {
      _probando = false;
      _resultado = ok
          ? '✅ El servidor respondió correctamente (GET /up).'
          : '❌ Sin respuesta. Revise la URL (debe ser https://...onrender.com). En el plan gratuito de Render el primer acceso puede tardar ~50 s.';
    });
  }

  Future<void> _guardar() async {
    final url = _url.text.trim();
    if (!url.startsWith('https://')) {
      setState(() => _resultado = 'La URL debe empezar con https:// (nada de localhost ni IPs locales).');
      return;
    }
    await Config.fijarApiBaseUrl(url);
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('URL guardada')));
      Navigator.of(context).pop();
    }
  }

  @override
  void dispose() {
    _url.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Ajustes rápidos')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        const Text('URL HTTPS del sistema web (Render)', style: TextStyle(fontWeight: FontWeight.bold)),
        const SizedBox(height: 8),
        TextField(
          controller: _url,
          keyboardType: TextInputType.url,
          decoration: const InputDecoration(border: OutlineInputBorder(), hintText: 'https://peaje-ia-web.onrender.com'),
        ),
        const SizedBox(height: 8),
        Text('Compilada con: ${Config.apiBaseUrlCompilada}', style: const TextStyle(fontSize: 12, color: Colors.grey)),
        const SizedBox(height: 16),
        Row(children: [
          Expanded(
            child: OutlinedButton.icon(
              onPressed: _probando ? null : _probar,
              icon: _probando ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.network_check),
              label: const Text('Probar conexión'),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(child: FilledButton.icon(onPressed: _guardar, icon: const Icon(Icons.save), label: const Text('Guardar'))),
        ]),
        TextButton(
          onPressed: () async {
            await Config.fijarApiBaseUrl(null);
            setState(() => _url.text = Config.apiBaseUrl);
          },
          child: const Text('Restablecer a la URL compilada'),
        ),
        if (_resultado != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_resultado!)),
      ]),
    );
  }
}
