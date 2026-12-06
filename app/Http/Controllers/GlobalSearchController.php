<?php
namespace App\Http\Controllers;
use App\Services\GlobalSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
final class GlobalSearchController extends Controller
{
    public function __invoke(Request $request,GlobalSearch $search)
    {
        $data=$request->validate(['q'=>'required|string|min:1|max:80','module'=>['nullable',Rule::in(array_keys(GlobalSearch::FIELDS))],'farm'=>'nullable|uuid','page'=>'nullable|integer|min:1|max:10000']);
        return response()->json($search->query($request->user(),$data))->header('Cache-Control','no-store, private');
    }
}
