<?php

namespace Database\Factories;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'rol' => Usuario::ROL_OPERADOR,
            'activo' => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(['rol' => Usuario::ROL_ADMIN]);
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }
}
