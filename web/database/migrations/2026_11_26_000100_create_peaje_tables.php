<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base de datos mínima del sistema de peaje: casetas, tarifas, vehículos, evidencias,
 * pasos (registro de cada vehículo procesado), alertas y configuraciones en caliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casetas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre');
            $table->string('ubicacion')->nullable();
            $table->string('carretera')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('tarifas', function (Blueprint $table) {
            $table->id();
            $table->string('categoria', 20);                            // moto | auto | minibus | bus | camion
            $table->unsignedTinyInteger('ejes');                        // 2..6 (6 = 6 o más)
            $table->decimal('monto_bs', 8, 2);
            $table->string('descripcion')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['categoria', 'ejes']);
        });

        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->string('placa', 12)->unique();
            $table->string('propietario')->nullable();
            $table->string('categoria', 20)->default('auto');
            $table->unsignedTinyInteger('ejes')->default(2);
            $table->string('marca')->nullable();
            $table->string('modelo')->nullable();
            $table->string('color')->nullable();
            $table->decimal('saldo_bs', 10, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->string('foto_referencia')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('evidencias', function (Blueprint $table) {
            $table->id();
            $table->string('mime', 40)->default('image/jpeg');
            $table->longText('contenido_base64');                       // imagen ANOTADA (sin recortes de rostros)
            $table->unsignedInteger('bytes')->default(0);
            $table->timestamps();
        });

        Schema::create('pasos', function (Blueprint $table) {
            $table->id();
            $table->string('placa', 12)->nullable()->index();
            $table->string('placa_cruda', 30)->nullable();
            $table->boolean('formato_bolivia')->default(false);
            $table->decimal('confianza_placa', 5, 3)->nullable();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();
            $table->foreignId('caseta_id')->nullable()->constrained('casetas')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('categoria_detectada', 20)->nullable();
            $table->decimal('confianza_categoria', 5, 3)->nullable();
            $table->string('categoria_cobrada', 20)->nullable();
            $table->unsignedTinyInteger('ejes_detectados')->nullable();
            $table->unsignedTinyInteger('ejes_cobrados')->nullable();
            $table->string('vista_vehiculo', 30)->nullable();
            $table->unsignedSmallInteger('pasajeros')->nullable();
            $table->decimal('monto_bs', 8, 2)->default(0);
            $table->decimal('saldo_antes_bs', 10, 2)->nullable();
            $table->decimal('saldo_despues_bs', 10, 2)->nullable();
            $table->string('estado_paso', 30)->index();                 // autorizado | sin_saldo | evasion | placa_ilegible
            $table->string('origen', 20)->default('web');               // web | movil | api | seeder
            $table->string('imagen_evidencia_path')->nullable();
            $table->decimal('latencia_ms', 10, 1)->nullable();
            $table->json('datos_inferencia')->nullable();
            $table->timestamp('detectado_at')->index();
            $table->timestamps();
        });

        Schema::create('alertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paso_id')->nullable()->constrained('pasos')->cascadeOnDelete();
            $table->foreignId('caseta_id')->nullable()->constrained('casetas')->nullOnDelete();
            $table->string('tipo', 30);                                 // evasion | sin_saldo | placa_ilegible | error_inferencia
            $table->string('nivel', 10)->default('alta');               // alta | media | baja
            $table->string('placa', 12)->nullable()->index();
            $table->string('mensaje', 500);
            $table->boolean('atendida')->default(false)->index();
            $table->foreignId('atendida_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('atendida_at')->nullable();
            $table->timestamps();
        });

        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 60)->unique();
            $table->text('valor')->nullable();
            $table->string('descripcion')->nullable();
            $table->boolean('es_secreto')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertas');
        Schema::dropIfExists('pasos');
        Schema::dropIfExists('evidencias');
        Schema::dropIfExists('vehiculos');
        Schema::dropIfExists('tarifas');
        Schema::dropIfExists('casetas');
        Schema::dropIfExists('configuraciones');
    }
};
