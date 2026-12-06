<?php
namespace App\Services;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
final class DashboardPreferences {
    public const WIDGETS=['animales'=>'Animales activos','fincas'=>'Fincas activas','alertas'=>'Alertas activas','produccion'=>'Producción del periodo','potreros'=>'Potreros y ocupación','salud'=>'Eventos sanitarios del periodo','finanzas'=>'Resumen financiero','sanidad'=>'Estado sanitario','reproduccion'=>'Estado reproductivo','agenda'=>'Agenda ganadera','graficas'=>'Gráficas y comparación entre fincas','mapa'=>'Mapa de fincas'];
    public const DEFAULT=['animales','fincas','alertas','produccion','finanzas','sanidad','reproduccion','agenda','graficas','mapa'];
    public static function validate(array $value):array{return Validator::make($value,['widgets'=>'required|array|min:1|max:12','widgets.*'=>['required','string','distinct',Rule::in(array_keys(self::WIDGETS))],'focus'=>'required|in:general,leche,reproduccion,finanzas,salud'])->validate();}
    public static function defaults():array{return ['focus'=>'general','widgets'=>self::DEFAULT];}
}
