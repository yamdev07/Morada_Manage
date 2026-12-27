<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreImageRequest;
use App\Models\Image;
use App\Models\Room;
use App\Repositories\Interface\ImageRepositoryInterface;
use Illuminate\Support\Facades\File;

class ImageController extends Controller
{
    public function __construct(
        private ImageRepositoryInterface $imageRepository
    ) {}

    public function store(StoreImageRequest $request, Room $room)
    {
        // Créer le répertoire s'il n'existe pas
        $path = public_path('img/room/'.$room->number);
        if (! File::exists($path)) {
            File::makeDirectory($path, 0755, true);
        }

        if (! is_dir($path) || ! is_writable($path)) {
            return redirect()
                ->route('room.show', ['room' => $room->id])
                ->with('failed', "Le dossier des photos n'est pas accessible en écriture sur le serveur. La photo n'a pas été enregistrée.");
        }

        $file = $request->file('image');

        try {
            $lastFileName = $this->imageRepository->uploadImage($path, $file);
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('room.show', ['room' => $room->id])
                ->with('failed', "La photo n'a pas pu être enregistrée : ".$e->getMessage());
        }

        // Le fichier a-t-il reellement atterri ? Trente photos ont ete
        // inscrites en base le 17 decembre 2026 sans qu'aucun fichier ne
        // survive : la fiche annoncait des photos que la page ne pouvait
        // pas afficher. Une ligne ne doit exister que si le fichier existe.
        if (! is_file($path.'/'.$lastFileName)) {
            return redirect()
                ->route('room.show', ['room' => $room->id])
                ->with('failed', "Le fichier n'a pas été écrit sur le serveur. Aucune photo n'a été ajoutée à la fiche.");
        }

        // Créer l'enregistrement Image
        Image::create([
            'room_id' => $room->id,
            'url' => $lastFileName,
            'user_id' => auth()->id(),
        ]);

        return redirect()
            ->route('room.show', ['room' => $room->id])
            ->with('success', 'Image uploaded successfully!');
    }

    public function destroy(Image $image)
    {
        $path = public_path('img/room/'.$image->room->number.'/'.$image->url);

        if (file_exists($path)) {
            unlink($path);
        }

        $image->delete();

        return redirect()
            ->back()
            ->with('success', 'Image "'.$image->url.'" has been deleted!');
    }
}
