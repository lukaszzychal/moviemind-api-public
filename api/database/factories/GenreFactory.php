<?php

namespace Database\Factories;

use App\Models\Genre;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<Genre>
 */
class GenreFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Model>
     */
    protected $model = Genre::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->randomElement([
            'Action', 'Adventure', 'Animation', 'Comedy', 'Crime', 'Drama',
            'Fantasy', 'Horror', 'Mystery', 'Romance', 'Science Fiction', 'Thriller',
        ]);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
        ];
    }
}
