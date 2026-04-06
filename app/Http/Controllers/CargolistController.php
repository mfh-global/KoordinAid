<?php

namespace App\Http\Controllers;

use App\Boxtribute\Repositories\LocationRepository;
use App\Boxtribute\Repositories\ShipmentRepository;
use App\Cargolist\OdsExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CargolistController {

    public function __construct(
        private readonly LocationRepository $locationRepository,
        private readonly OdsExporter $odsExporter
    ) {}

    public function index(Request $request): Response|HttpResponse
    {
        if ($request->filled('location')) {
            return $this->download($request->input('location'));
        }

       // $driveFolders = $this->googleDriveApi->getShipmentFolders();
        $boxtributeLocations = $this->locationRepository->getLocations();
    

        return Inertia::render("CargoList/Index", [
            'locations' => $boxtributeLocations,
           // 'driveFolders' => $driveFolders,
            'success' => $request->input('success') ?? false
        ]);
    }

    public function download(string $location): HttpResponse
    {
        $cargolistSheet = $this->odsExporter->generateOdsFile($location);
        $content = $this->odsExporter->getOdsAsDownload($cargolistSheet);
        
        return response($content)
            ->header('Content-Type', 'application/vnd.oasis.opendocument.spreadsheet')
            ->header('Content-Disposition', 'attachment; filename="cargo_list_' . date('Ymd_His') . '.ods"')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
