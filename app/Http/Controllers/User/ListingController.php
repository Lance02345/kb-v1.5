<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Exports\UsersExport;
use App\Exports\PackagesExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Carmake;
use App\Models\Carmodel;
use App\Models\Category;
use App\Models\Favourites; // Import the Favorite model at the top of your controller
use App\Models\City;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\Carevent;
use App\Models\Garage;
use App\Models\SparePart;
use Intervention\Image\Facades\Image;
use App\Models\Vehicle;
use App\Models\Vehicle_photo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use PhpParser\Node\Expr\List_;
use App\Models\User;
use App\Support\JourneyMailer;
use App\Support\ListingBilling;
use App\Support\ListingReview;
use App\Support\OptimizedImageStore;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Log;


class ListingController extends Controller
{
    public function __construct(private OptimizedImageStore $optimizedImageStore)
    {
    }

    private function authorizeListing(Listing $listing): void
    {
        abort_unless((int) $listing->user_id === (int) Auth::id(), 403);
    }

    private function authorizeVehicleListing(Listing $listing, Vehicle $vehicle): void
    {
        $this->authorizeListing($listing);
        // Both ids come from the URL, so make sure they belong together.
        abort_unless((int) $vehicle->listing_id === (int) $listing->id, 404);
    }

    public function model(Request $request)
    {
        $data = Carmodel::select('model', 'id')
            ->where('make_id', $request->id)
            ->orderBy('model')
            ->get();
        return response()->json($data);//then sent this data to aax success
    }
    public function my_list()
    {
        return $this->index_vehiclesale();
    }


    public function pending_list()
    {
        return $this->renderSellerListings('Pending', 'Pending Listings');
    }

    public function active_list()
    {
        return $this->renderSellerListings('Approved', 'Active Listings');
    }
    public function sold_list()
    {
        return $this->renderSellerListings('Sold', 'Sold Listings');
    }
    public function expired_list()
    {
        return $this->renderSellerListings('Expired', 'Expired Listings');
    }
    public function archived_list()
    {
        $listings = Listing::where('ads_status', 'Archived')->where('user_id', Auth::id())->get();
        $vehicles = Vehicle::all();
        return view('user.archived_list', compact('listings', 'vehicles'));
    }
    public function userevent()
    {

        $carevents = Carevent::with(['listing.package', 'invoice'])->where('user_id', Auth::id())->get();
        return view('user.index_carevent', compact('carevents'));


    }


    public function favourites()
    {

        return view('user.favourites');

    }



    public function showFavoriteVehicles()
    {
        $user = auth()->user();
        $favoriteVehicles = $user->favorites()->whereHas('vehicle', fn ($query) => $query->fromActiveSellers())->get();

        $listings = Listing::all(); // Retrieve the listings data

        return view('user.favourites', compact('favoriteVehicles', 'listings'));
    }





    //Post the ad or the list page
    public function new_listing()
    {
        return view('user.new_listing');
    }
    public function index_vehiclesale()
    {
        return $this->renderSellerListings();
    }

    public function quickAction(Request $request, Listing $listing)
    {
        if ((int) $listing->user_id !== (int) Auth::id()) {
            abort(403);
        }

        // Only cars are sold or renewed here. A part's paid promotion must not be extended for free.
        abort_unless($listing->vehicles()->exists(), 404);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['mark_sold', 'mark_active', 'renew_30d'])],
        ]);

        $needsReview = strtolower((string) $listing->ads_status) === 'pending' || !empty($listing->review_reason);
        if ($validated['action'] === 'mark_active' && $needsReview) {
            return back()->with('success', 'This listing is waiting for our team to review it.');
        }

        $message = 'Listing updated successfully.';
        switch ($validated['action']) {
            case 'mark_sold':
                $listing->ads_status = 'Sold';
                $message = 'Listing marked as sold.';
                break;
            case 'mark_active':
                $listing->ads_status = 'Approved';
                // Without a future end date it would be taken down again on the next run.
                if ($listing->endDate()?->lt(Carbon::today())) {
                    $listing->ads_duration = Carbon::now()->addDays(30)->format('Y-m-d');
                }
                $message = 'Listing marked as active.';
                break;
            case 'renew_30d':
                $endDate = $listing->endDate();
                $baseDate = $endDate?->isFuture() ? $endDate : Carbon::now();
                if ($listing->isExpired()) {
                    $listing->ads_status = 'Approved';
                }
                $listing->ads_duration = $baseDate->copy()->addDays(30)->format('Y-m-d');
                $message = 'Listing renewed for 30 days.';
                break;
        }

        $listing->save();

        return back()->with('success', $message)->with('action_success', true);
    }

    private function renderSellerListings(?string $statusFilter = null, string $pageTitle = 'My Listings Dashboard')
    {
        $allListings = Listing::with(['category', 'city'])
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->get();

        $allVehicles = Vehicle::with('carmodel.carmake')
            ->whereIn('listing_id', $allListings->pluck('id'))
            ->get();

        $otherItems = $this->nonVehicleItems($allListings->pluck('id')->all());

        // Deleting a part, garage or event leaves its billing record behind. Those are not listings.
        $vehicleListingIds = $allVehicles->pluck('listing_id')->flip();
        $allListings = $allListings
            ->filter(fn ($listing) => $vehicleListingIds->has($listing->id) || isset($otherItems[$listing->id]))
            ->values();

        $listings = $allListings->values();
        if (!empty($statusFilter)) {
            $targetStatus = strtolower($statusFilter);
            $listings = $allListings->filter(function ($listing) use ($targetStatus) {
                return strtolower((string) $listing->ads_status) === $targetStatus;
            })->values();
        }

        $search = trim((string) request('q', ''));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $listings = $listings->filter(function ($listing) use ($allVehicles, $otherItems, $needle) {
                $vehicle = $allVehicles->firstWhere('listing_id', $listing->id);
                if (!$vehicle) {
                    $item = $otherItems[$listing->id];

                    return mb_stripos("{$item['type']} {$item['title']} {$item['location']} {$listing->id}", $needle) !== false;
                }

                $haystack = implode(' ', [
                    $vehicle->carmodel->carmake->make ?? '',
                    $vehicle->carmodel->model ?? '',
                    $vehicle->year_of_build ?? '',
                    $vehicle->vehicle_type ?? '',
                    optional($listing->city)->city ?? '',
                    $listing->id ?? '',
                ]);

                return mb_stripos($haystack, $needle) !== false;
            })->values();
        }

        $sort = (string) request('sort', 'newest');
        $listings = $listings->sort(function ($a, $b) use ($sort, $allVehicles, $otherItems) {
            $vehicleA = $allVehicles->firstWhere('listing_id', $a->id);
            $vehicleB = $allVehicles->firstWhere('listing_id', $b->id);
            $priceA = (float) ($vehicleA->price ?? $otherItems[$a->id]['price'] ?? 0);
            $priceB = (float) ($vehicleB->price ?? $otherItems[$b->id]['price'] ?? 0);
            $viewsA = (int) ($vehicleA->views ?? 0);
            $viewsB = (int) ($vehicleB->views ?? 0);

            switch ($sort) {
                case 'oldest':
                    return $a->created_at <=> $b->created_at;
                case 'price_low':
                    return $priceA <=> $priceB;
                case 'price_high':
                    return $priceB <=> $priceA;
                case 'views_high':
                    return $viewsB <=> $viewsA;
                case 'newest':
                default:
                    return $b->created_at <=> $a->created_at;
            }
        })->values();

        $vehicles = $allVehicles->whereIn('listing_id', $listings->pluck('id'))->values();

        $statusCounts = $allListings
            ->groupBy(function ($listing) {
                return strtolower((string) $listing->ads_status);
            })
            ->map->count();

        $statusTotals = [
            'total' => $allListings->count(),
            'active' => ($statusCounts->get('approved', 0) + $statusCounts->get('active', 0)),
            'pending' => $statusCounts->get('pending', 0),
            'sold' => $statusCounts->get('sold', 0),
            'expired' => $statusCounts->get('expired', 0),
        ];

        $expiringSoon = $allListings->filter(function ($listing) {
            if (empty($listing->ads_duration)) {
                return false;
            }

            try {
                $expiryDate = Carbon::parse($listing->ads_duration);
                return $expiryDate->isFuture() && $expiryDate->lte(Carbon::now()->copy()->addDays(7));
            } catch (\Throwable $e) {
                return false;
            }
        })->count();

        $alerts = [
            'pending' => $allListings->where('ads_status', 'Pending')->count(),
            'low_views' => $allVehicles->where('views', '<', 20)->count(),
            'expiring_soon' => $expiringSoon,
        ];

        $totalViews = (int) $allVehicles->sum('views');
        $avgViews = $allVehicles->count() > 0 ? round($totalViews / $allVehicles->count(), 1) : 0;
        $topVehicles = $allVehicles->sortByDesc('views')->take(3)->values();
        $topListings = $topVehicles->map(function ($vehicle) use ($allListings) {
            return [
                'vehicle' => $vehicle,
                'listing' => $allListings->firstWhere('id', $vehicle->listing_id),
            ];
        })->filter(fn ($item) => !empty($item['listing']))->values();

        $recommendations = [];
        $quality = [];
        foreach ($listings as $listing) {
            $vehicle = $vehicles->firstWhere('listing_id', $listing->id);
            if (!$vehicle) {
                $recommendations[$listing->id] = [];
                $quality[$listing->id] = ['score' => 0, 'missing' => ['Vehicle data missing']];
                continue;
            }

            $tips = [];
            $missing = [];
            $imageFields = [
                'front_img',
                'back_img',
                'right_img',
                'left_img',
                'interiorf_img',
                'interiorb_img',
                'engine_img',
                'opt_img1',
                'opt_img2',
                'opt_img3',
            ];

            $imageCount = 0;
            foreach ($imageFields as $field) {
                if (!empty($vehicle->{$field})) {
                    $imageCount++;
                }
            }

            if ($imageCount < 6) {
                $tips[] = 'Add more photos to increase buyer trust.';
                $missing[] = 'More photos';
            }
            if ((int) $vehicle->views < 20) {
                $tips[] = 'Low views detected. Consider boosting this listing.';
            }
            if (strtolower((string) $listing->ads_status) === 'pending') {
                $tips[] = 'This listing is pending review.';
            }
            if (empty($vehicle->price) || (float) $vehicle->price <= 0) {
                $missing[] = 'Valid price';
            }
            if (empty($vehicle->mileage) && $vehicle->mileage !== 0) {
                $missing[] = 'Mileage';
            }
            if (mb_strlen(trim(strip_tags((string) $vehicle->description))) < 80) {
                $missing[] = 'Detailed description';
                $tips[] = 'Add a richer description (features, service history, condition).';
            }
            if (empty($listing->city_id)) {
                $missing[] = 'City';
            }

            $checks = 5;
            $met = $checks - count(array_unique($missing));
            if ($met < 0) {
                $met = 0;
            }
            $score = (int) round(($met / $checks) * 100);

            $recommendations[$listing->id] = $tips;
            $quality[$listing->id] = [
                'score' => $score,
                'missing' => array_values(array_unique($missing)),
            ];
        }

        $analytics = [
            'total_views' => $totalViews,
            'average_views' => $avgViews,
            'top_listings' => $topListings,
        ];

        return view('user.index_vehiclesale', [
            'listings' => $listings,
            'vehicles' => $vehicles,
            'otherItems' => $otherItems,
            'allListings' => $allListings,
            'statusFilter' => $statusFilter,
            'pageTitle' => $pageTitle,
            'alerts' => $alerts,
            'analytics' => $analytics,
            'recommendations' => $recommendations,
            'quality' => $quality,
            'statusTotals' => $statusTotals,
            'searchQuery' => $search,
            'sortBy' => $sort,
        ]);
    }

    /** Spare parts, garages and events for the dashboard, keyed by listing ID. */
    private function nonVehicleItems(array $listingIds): array
    {
        $items = [];

        foreach (SparePart::with('listing')->whereIn('listing_id', $listingIds)->get() as $part) {
            $items[$part->listing_id] = [
                'type' => 'Spare part',
                'title' => trim($part->make . ' - ' . $part->item_name, ' -'),
                'image' => $part->front_img ? 'storage/photos/' . $part->front_img : null,
                'location' => $part->location,
                'price' => $part->price,
                'view' => route('sparepart', $part->id),
                'edit' => route('user.sparepartsedit', $part->id),
                'delete' => route('user.sparepartsdestroy', $part->id),
                'promote' => route('user.packages', $part->listing_id),
                'promoted_until' => $part->promotedUntil(),
            ];
        }

        foreach (Garage::whereIn('listing_id', $listingIds)->get() as $garage) {
            $items[$garage->listing_id] = [
                'type' => 'Garage',
                'title' => $garage->garage_title,
                'image' => $garage->front_img ? 'storage/' . ltrim($garage->front_img, '/') : null,
                'location' => $garage->garage_location,
                'price' => null,
                'view' => route('garage.show', $garage->id),
                'edit' => null,
                'delete' => null,
            ];
        }

        foreach (Carevent::whereIn('listing_id', $listingIds)->get() as $event) {
            $items[$event->listing_id] = [
                'type' => 'Event',
                'title' => $event->event_title,
                'image' => $event->event_image ? 'storage/photos/' . $event->event_image : null,
                'location' => $event->event_location,
                'price' => $event->ticket_price,
                'view' => route('events.show', ['id' => $event->id]),
                'edit' => route('user.edit_carevent', $event->id),
                'delete' => route('user.delete_carevent', $event->id),
            ];
        }

        return $items;
    }

    public function create_vehiclesale(Request $request)
    {
        $arr['categories'] = Category::all();
        $arr['cities'] = City::orderBy('city')->get();
        $arr['makes'] = Carmake::orderBy('make')->get();
        $arr['models'] = Carmodel::select('model', 'id')->where('make_id', $request->id)->orderBy('model')->get(20);
        $arr['packages'] = Package::where('package_featured', null)->orderBy('id', 'desc')->get();
        return view('user.create_vehiclesale')->with($arr);
    }
    public function create_listing2()
    {
        $arr['categories'] = Category::all();
        $arr['cities'] = City::orderBy('city')->get();
        $arr['makes'] = Carmake::orderBy('make')->get();
        $arr['models'] = Carmodel::orderBy('model')->get();
        $arr['packages'] = Package::where('package_featured', null)->orderBy('id', 'desc')->get();
        return view('user.create_listing2')->with($arr);
    }



    public function store_vehiclesale(Request $request, Listing $listing, Vehicle $vehicle)
    {
        Log::info('Starting store_vehiclesale process.');
        DB::beginTransaction();

        try {
            $this->validate($request, [
                'category' => 'required',
                'city' => 'required',
                'model_id' => 'required',
                'year_of_build' => 'required',
                'condition' => 'required',
                'mileage' => '',
                'transmission' => 'required',
                'fuel_type' => 'required',
                'exchange' => 'required',
                'price' => 'required',
                'description' => 'required',
                'body_type' => 'required',
                'duty_type' => 'required',
                'interior_type' => 'required',
                'engine_size' => 'required',
                'front_img' => 'required|file|max:20480|mimetypes:image/*',
                'back_img' => 'required|file|max:20480|mimetypes:image/*',
                'right_img' => 'required|file|max:20480|mimetypes:image/*',
                'left_img' => 'required|file|max:20480|mimetypes:image/*',
                'interiorf_img' => 'required|file|max:20480|mimetypes:image/*',
                'interiorb_img' => 'required|file|max:20480|mimetypes:image/*',
                'opt_img1' => 'nullable|file|max:20480|mimetypes:image/*',
                'opt_img2' => 'nullable|file|max:20480|mimetypes:image/*',
                'opt_img3' => 'nullable|file|max:20480|mimetypes:image/*',
                'vehicle_type' => 'required',
                'color' => 'required',
            ]);

            $listing->category_id = $request->category;
            $listing->city_id = $request->city;
            $listing->user_id = Auth::id();
            $listing->ads_status = 'Pending';
            $listing->save();

            $currentId = $listing->id;
            $imageFields = ['front_img', 'back_img', 'right_img', 'left_img', 'interiorf_img', 'interiorb_img', 'engine_img', 'opt_img1', 'opt_img2', 'opt_img3'];

            foreach ($imageFields as $fieldName) {
                if ($request->hasFile($fieldName)) {
                    $vehicle->$fieldName = $this->storeProcessedVehicleImage($request->file($fieldName), $fieldName);
                }
            }

            $price = str_replace(',', '', $request->input('price'));
            $default_view = 0;

            $vehicle->listing_id = $currentId;
            $vehicle->model_id = $request->model_id;
            $vehicle->year_of_build = $request->year_of_build;
            $vehicle->title = $request->title;
            $vehicle->condition = $request->condition;
            $vehicle->mileage = $request->mileage;
            $vehicle->transmission = $request->transmission;
            $vehicle->fuel_type = $request->fuel_type;
            $vehicle->exchange = $request->exchange;
            $vehicle->price = $price;
            $vehicle->description = $request->description;
            $vehicle->body_type = $request->body_type;
            $vehicle->duty_type = $request->duty_type;
            $vehicle->interior_type = $request->interior_type;
            $vehicle->engine_size = $request->engine_size;
            $vehicle->vehicle_type = $request->vehicle_type;
            $vehicle->color = $request->color;
            $vehicle->views = $default_view;
            $vehicle->save();

            $billing = ListingBilling::applyFreePackageToListing($listing);
            $held = ListingReview::check($listing, $vehicle, $request);

            DB::commit();
            Log::info('Vehicle saved successfully.', ['vehicle_id' => $vehicle->id]);
            $listing->load('user');
            JourneyMailer::sendVehicleListingSubmitted($listing, $vehicle);

            $billing['invoice']->load('user', 'package');
            JourneyMailer::sendInvoiceGenerated($billing['invoice']);

            return redirect()
                ->route('user.index_vehiclesale')
                ->with('success', $held
                    ? 'Vehicle listing added. Our team will check it before buyers can see it.'
                    : 'Vehicle listing added successfully. Free package + invoice applied.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('store_vehiclesale failed', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'user_id' => Auth::id(),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return back()
                ->withInput()
                ->withErrors(['submit' => 'We could not submit your listing. Please try again or use JPG/PNG if the issue persists.']);
        }
    }
    
    public function show_vehiclesale(Listing $listing, Vehicle $vehicle)
    {
        $this->authorizeVehicleListing($listing, $vehicle);

        $arr['categories'] = Category::all();
        $arr['cities'] = City::orderBy('city')->get();
        $arr['makes'] = Carmake::orderBy('make')->get();
        $arr['models'] = Carmodel::orderBy('model')->get();
        $arr['listing'] = $listing;
        $arr['vehicle'] = $vehicle;

        return view('user.show_vehiclesale')->with($arr);
    }

    public function edit_vehiclesale(Listing $listing, Vehicle $vehicle)
    {
        $this->authorizeVehicleListing($listing, $vehicle);

        $selectedMakeId = optional($vehicle->carmodel)->make_id;

        $arr['categories'] = Category::all();
        $arr['cities'] = City::orderBy('city')->get();
        $arr['makes'] = Carmake::orderBy('make')->get();
        $arr['models'] = Carmodel::query()
            ->when($selectedMakeId, fn ($query) => $query->where('make_id', $selectedMakeId))
            ->orderBy('model')
            ->get();
        $arr['listing'] = $listing;
        $arr['packages'] = Package::all();
        $arr['vehicle'] = $vehicle;
        $arr['vehiclephotos'] = Vehicle_photo::all();

        return view('user.edit_vehiclesale')->with($arr);
    }
    public function update_vehiclesale(Request $request, Listing $listing, Vehicle $vehicle)
    {
        $this->authorizeVehicleListing($listing, $vehicle);

        $this->validate($request, [
            'front_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'back_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'right_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'left_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'interiorf_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'interiorb_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'engine_img' => 'nullable|file|max:20480|mimetypes:image/*',
            'opt_img1' => 'nullable|file|max:20480|mimetypes:image/*',
            'opt_img2' => 'nullable|file|max:20480|mimetypes:image/*',
            'opt_img3' => 'nullable|file|max:20480|mimetypes:image/*',
        ]);


        $listing->city_id = $request->city;
        $listing->update();

        $currentId = $listing->id;

        // Handle file uploads with orientation fix and watermark fallback.
        if ($request->hasFile('front_img')) {
            $front_imgStore = $this->storeProcessedVehicleImage($request->file('front_img'), 'front_img');
        }

        if ($request->hasFile('back_img')) {
            $back_imgStore = $this->storeProcessedVehicleImage($request->file('back_img'), 'back_img');
        }

        if ($request->hasFile('right_img')) {
            $right_imgStore = $this->storeProcessedVehicleImage($request->file('right_img'), 'right_img');
        }

        if ($request->hasFile('left_img')) {
            $left_imgStore = $this->storeProcessedVehicleImage($request->file('left_img'), 'left_img');
        }

        if ($request->hasFile('interiorf_img')) {
            $interiorf_imgStore = $this->storeProcessedVehicleImage($request->file('interiorf_img'), 'interiorf_img');
        }
        // interior back image upload code
        if ($request->hasFile('interiorb_img')) {
            $interiorb_imgStore = $this->storeProcessedVehicleImage($request->file('interiorb_img'), 'interiorb_img');
        }

        if ($request->hasFile('engine_img')) {
            $engine_imgStore = $this->storeProcessedVehicleImage($request->file('engine_img'), 'engine_img');
        }

        if ($request->hasFile('opt_img1')) {
            $opt_img1Store = $this->storeProcessedVehicleImage($request->file('opt_img1'), 'opt_img1');
        } else {
            $opt_img1Store = '';
        }

        if ($request->hasFile('opt_img2')) {
            $opt_img2Store = $this->storeProcessedVehicleImage($request->file('opt_img2'), 'opt_img2');
        } else {
            $opt_img2Store = '';
        }

        if ($request->hasFile('opt_img3')) {
            $opt_img3Store = $this->storeProcessedVehicleImage($request->file('opt_img3'), 'opt_img3');
        } else {
            $opt_img3Store = '';
        }


        $price = str_replace(',', '', $request->input('price'));


        $vehicle->listing_id = $currentId;
        $vehicle->model_id = $request->model_id;
        $vehicle->year_of_build = $request->year_of_build;
        $vehicle->condition = $request->condition;
        $vehicle->mileage = $request->mileage;
        $vehicle->transmission = $request->transmission;
        $vehicle->fuel_type = $request->fuel_type;
        $vehicle->exchange = $request->exchange;
        $vehicle->price = $price;
        $vehicle->description = $request->description;
        $vehicle->body_type = $request->body_type;
        $vehicle->duty_type = $request->duty_type;
        $vehicle->interior_type = $request->interior_type;
        $vehicle->engine_size = $request->engine_size;
        $vehicle->vehicle_type = $request->vehicle_type;
        $vehicle->color = $request->color;

        if ($request->hasFile('front_img')) {
            $vehicle->front_img = $front_imgStore;
        }
        if ($request->hasFile('back_img')) {
            $vehicle->back_img = $back_imgStore;
        }
        if ($request->hasFile('right_img')) {
            $vehicle->right_img = $right_imgStore;
        }
        if ($request->hasFile('left_img')) {
            $vehicle->left_img = $left_imgStore;
        }
        if ($request->hasFile('interiorf_img')) {
            $vehicle->interiorf_img = $interiorf_imgStore;
        }
        if ($request->hasFile('interiorb_img')) {
            $vehicle->interiorb_img = $interiorb_imgStore;
        }
        if ($request->hasFile('engine_img')) {
            $vehicle->engine_img = $engine_imgStore;
        }
        if ($request->hasFile('opt_img1')) {
            $vehicle->opt_img1 = $opt_img1Store;
        }
        if ($request->hasFile('opt_img2')) {
            $vehicle->opt_img2 = $opt_img2Store;
        }
        if ($request->hasFile('opt_img3')) {
            $vehicle->opt_img3 = $opt_img3Store;
        }

        $vehicle->update();
        // Otherwise a clean car could be approved and then edited into a scam.
        if ($vehicle->wasChanged(['price', 'description', 'model_id']) || $request->allFiles()) {
            ListingReview::check($listing, $vehicle, $request);
        }
        $listing->load('user');
        JourneyMailer::sendListingEdited($listing, $vehicle, 'vehicle');

        /* if ($request->hasFile('images')) 
         {
             $photos = $request->file('images');
             $i = 1;
            foreach ($photos as $image) {
                $name = time().'-'.$image->getClientOriginalName();
                $name = str_replace('','-',$name);
                $image->storeAs('public/photos', $name);
               #$vehicle_photo->photo = $name;
               #$vehicle_photo->vehicle_id = $vehicle->id;
               #$vehicle_photo->save(); 
               $vehicle->vehiclephotos()->update(['photo' => $name,'photo_postion' => $i++]);
             }     
           }  */

        return redirect()->route('user.edit_vehiclesale', [$listing->id, $vehicle->id])->with('success', 'Updated');

    }
    public function delete_vehiclesale(Listing $listing, Vehicle $vehicle)
    {
        $this->authorizeVehicleListing($listing, $vehicle);

        Storage::delete(
            'public/photos/' . $vehicle->front_img,
            'public/photos/' . $vehicle->back_img,
            'public/photos/' . $vehicle->right_img,
            'public/photos/' . $vehicle->left_img,
            'public/photos/' . $vehicle->interiorf_img,
            'public/photos/' . $vehicle->interiorb_img,
            'public/photos/' . $vehicle->engine_img,
            'public/photos/' . $vehicle->opt_img1,
            'public/photos/' . $vehicle->opt_img2,
            'public/photos/' . $vehicle->opt_img3
        );

        /* $vehicle_photos = Vehicle_photo::where('vehicle_id', $vehicle->id)->get();
         foreach ($vehicle_photos as $vehicle_photo){       
                 Storage::delete('public/photos/'.$vehicle_photo->photo);
                 $vehicle_photo->delete();
         } */

        $vehicle->delete();
        $listing->delete();
        return redirect()->route('user.index_vehiclesale')->with('success', 'Removed successfully');
    }

    /* This where Carehire Logic is handled */
    public function index_carhire()
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }

    public function create_carhire()
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }

    public function store_carhire(Request $request, Listing $listing, Vehicle $vehicle)
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }


    public function edit_carhire(Listing $listing, Vehicle $vehicle)
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }

    public function update_carhire(Request $request, Listing $listing, Vehicle $vehicle)
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }

    public function show_carhire(Listing $listing, Vehicle $vehicle)
    {
        return redirect()->route('user.new_listing')->with('info', 'Car hire is temporarily unavailable.');
    }

    // public function delete_carhire($listing, $vehicle)
    // {

    //     $vehicle = Vehicle::find($vehicle);
    //     $listing = Listing::find($listing);

    //     Storage::delete(
    //         'public/photos/' . $vehicle->front_img,
    //         'public/photos/' . $vehicle->back_img,
    //         'public/photos/' . $vehicle->right_img,
    //         'public/photos/' . $vehicle->left_img,
    //         'public/photos/' . $vehicle->interiorf_img,
    //         'public/photos/' . $vehicle->interiorb_img,
    //         'public/photos/' . $vehicle->opt_img1,
    //         'public/photos/' . $vehicle->opt_img2,
    //         'public/photos/' . $vehicle->opt_img3
    //     );

    //     $vehicle->delete();
    //     $listing->delete();
    //     return redirect()->route('user.index_carhire')->with('success', 'removed successfully');
    // }

    private function storeProcessedVehicleImage(UploadedFile $image, string $fieldPrefix): string
    {
        return basename($this->optimizedImageStore->storePublicImage(
            $image,
            'photos',
            $fieldPrefix,
            public_path('watermark/KINGSBRIDGE.png')
        ));
    }

    public function invoice(Listing $listing, Vehicle $vehicle)
    {
        $this->authorizeVehicleListing($listing, $vehicle);

        $arr['categories'] = Category::all();
        $arr['cities'] = City::all();
        $arr['makes'] = Carmake::all();
        $arr['models'] = Carmodel::all();
        $arr['listing'] = $listing;
        $arr['vehicle'] = $vehicle;
        $arr['packages'] = Package::all();

        return view('user.invoice')->with($arr);
    }

    public function packages(Request $request, Listing $listing)
    {
        $this->authorizeListing($listing);

        $part = SparePart::where('listing_id', $listing->id)->first();

        // Every listing already has the free plan, so only the paid ones promote it.
        $arr['packages'] = Package::forSale()->get();
        $arr['listing'] = $listing;
        $arr['itemName'] = $part ? "{$part->make} - {$part->item_name}" : $listing->vehicles()->first()?->label();
        $arr['section'] = $part ? 'Vehicle Parts' : 'the Marketplace';

        return view('user.packages')->with($arr);

    }

    public function packageupdate(Request $request, Listing $listing)
    {
        $this->authorizeListing($listing);

        $validated = $request->validate([
            'package_id' => ['required', 'integer', 'exists:packages,id'],
        ]);

        // The package is only applied once its invoice is paid (ListingBilling::activateInvoicePackage).
        return redirect()->route('user.checkout', [
            'listing_id' => $listing->id,
            'package_id' => $validated['package_id'],
        ]);
    }

    public function checkout(Request $request)
    {
        $listing = Listing::findOrFail($request->listing_id);
        $this->authorizeListing($listing);

        $arr['packages'] = Package::all();
        $arr['listing'] = $listing->id;
        $arr['packageid'] = $request->package_id;

        return view('user.checkout')->with($arr);
    }

    public function post_invoice(Request $request)
    {
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
            'package_id' => ['required', 'integer', 'exists:packages,id'],
        ]);

        $listing = Listing::findOrFail($validated['listing_id']);
        $this->authorizeListing($listing);

        // Never trust a price or owner sent by the browser.
        $package = Package::findOrFail($validated['package_id']);
        if (!$package->is_active) {
            return redirect()->route('user.packages', $listing->id)->with('error', 'That package is no longer available. Please choose another one.');
        }

        abort_if($package->package_amount === null, 422, 'This package has no price set.');

        $isFree = (int) $package->package_amount === 0;

        $invoice = Invoice::create([
            'user_id' => Auth::id(),
            'bill_to' => Auth::user()->name,
            'generate_date' => Carbon::now()->format('Y-m-d'),
            'due_date' => Carbon::now()->addDays(3)->format('Y-m-d'),
            'package_id' => $package->id,
            'listing_id' => $listing->id,
            'status' => $isFree ? 'PAID' : 'UNPAID',
            'total' => $package->package_amount,
        ]);

        if ($isFree) {
            ListingBilling::activateInvoicePackage($invoice);
        }

        $invoice->load('user', 'package');
        JourneyMailer::sendInvoiceGenerated($invoice);

        return redirect()->route('user.invoice.show', $invoice->id)->with('success', 'Added');
    }


    public function export()
    {
        return Excel::download(new UsersExport, 'users.xlsx');
    }
    public function exportpackage()
    {
        return Excel::download(new PackagesExport, 'packages.xlsx');
    }


}
