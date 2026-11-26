import 'package:material_ui/material_ui.dart';

import 'config.dart';
import 'pantallas/inicio.dart';
import 'pantallas/login.dart';
import 'servicios/auth.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await Config.cargar();
  runApp(const PeajeApp());
}

class PeajeApp extends StatelessWidget {
  const PeajeApp({super.key});

  static const azul = Color(0xFF0F2A4A);
  static const amarillo = Color(0xFFF2B705);

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Peaje IA',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: azul, primary: azul, secondary: amarillo),
        useMaterial3: true,
        appBarTheme: const AppBarTheme(backgroundColor: azul, foregroundColor: Colors.white),
      ),
      home: AuthServicio.instancia.autenticado ? const InicioPantalla() : const LoginPantalla(),
    );
  }
}
