<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Request;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\SearchSuggestionController;
use App\Http\Controllers\GarageController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\ComparisonController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\CarmakeController;
use App\Http\Controllers\Admin\CarmodelController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\CountyController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\AlluserController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\AdminListingController;
use App\Http\Controllers\Admin\AdminInvoiceController;
use App\Http\Controllers\User\ListingController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\CareventController;
use App\Http\Controllers\MpesaSTKPUSHController;
use App\Http\Controllers\TumaPaymentController;
use App\Http\Controllers\TumaWebhookController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\EmailActionController;
use App\Http\Controllers\SharePreviewController;
use App\Models\Carevent;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', [PagesController::class, 'index'])->name('index');
Route::get('/marketplace', [PagesController::class, 'marketplace'])->name('marketplace.index');
Route :: get ('carmodel',  [PagesController::class, 'carmodel'])->name('carmodel');
Route :: get ('category',  [PagesController::class, 'category'])->name('category');
Route :: get ('single',  [PagesController::class, 'single'])->name('single');
Route :: get ('about_us',  [PagesController::class, 'about_us'])->name('about_us');
Route :: get ('ad_list_view',  [PagesController::class, 'ad_list_view'])->name('ad_list_view');
Route :: get ('blog',  [PagesController::class, 'blog'])->name('blog');
Route :: get ('contact_us',  [PagesController::class, 'contact_us'])->name('contact_us');
Route::post('contact_us', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.send');
Route :: get ('signup',  [PagesController::class, 'signup'])->name('signup');
Route :: get ('carevent',  [CareventController::class, 'index'])->name('carevent');
Route:: get('events', [PagesController::class, 'events'])->name('event');
Route::get('/events/{id}', [PagesController::class, 'show'])->name('events.show');


Route::get('forget-password', [ForgotPasswordController::class, 'showForgetPasswordForm'])->name('forget.password.get');
Route::post('forget-password', [ForgotPasswordController::class, 'submitForgetPasswordForm'])->name('forget.password.post'); 
Route::get('reset-password/{token}', [ForgotPasswordController::class, 'showResetPasswordForm'])->name('reset.password.get');
Route::post('reset-password', [ForgotPasswordController::class, 'submitResetPasswordForm'])->name('reset.password.post');






Route :: get ('user/login',  [PagesController::class, 'login'])->name('user.login');
Route :: get ('package',  [PagesController::class, 'package'])->name('package');
Route :: get ('register',  [PagesController::class, 'register'])->name('register');
Route::get('vehicle_search', function () {
    $query = array_filter([
        'make' => request('make'),
        'model' => request('model') ?: request('model_id'),
        'city' => request('city'),
        'minPrice' => request('min_price'),
        'maxPrice' => request('max_price'),
    ], function ($value) {
        return $value !== null && $value !== '';
    });

    return redirect()->route('marketplace.index', $query);
})->name('vehicle_search');

Route::get('vehicle_filter/{id}', function ($id) {
    return redirect()->route('marketplace.index', ['model' => $id]);
})->name('vehicle_filter');

Route::get('listing_filter/{id}', function ($id) {
    return redirect()->route('marketplace.index', ['city' => $id]);
})->name('listing_filter');

Route::get('vehicleslist', function () {
    return redirect()->route('marketplace.index');
})->name('vehicleslist');

Route::get('vehicles_list', function () {
    return redirect()->route('marketplace.index');
})->name('vehicles_list');
Route :: get ('vehicle/{listing}/{vehicle}',  [PagesController::class, 'vehicle'])->name('vehicle');
Route :: get ('post_ad_form',  [PagesController::class, 'post_ad_form'])->name('post_ad_form');
Route :: get ('single_blog',  [PagesController::class, 'single_blog'])->name('single_blog');
Route :: get ('terms_condition',  [PagesController::class, 'terms_condition'])->name('terms_condition');
Route::post('/add-to-favorites', [PagesController::class, 'addToFavorites'])->middleware('auth:web')->name('addtofavourites');
Route::post('/location', [PagesController::class, 'updateUserLocation'])->name('location.set');
Route::get('/search/suggestions', SearchSuggestionController::class)->name('search.suggestions');
Route::get('/compare', [ComparisonController::class, 'index'])->name('compare.index');
Route :: get ('favourite_list',  [ListingController::class, 'showFavoriteVehicles'])->middleware('auth:web')->name('favourite_list');
Route::get('/garages', [GarageController::class, 'index'])->name('garages.index');
Route::get('/garage/{garage}', [GarageController::class, 'show'])->name('garage.show');
Route::get('/sparepartssearch', [SparePartController::class, 'spare_parts_search'])->name('spare_parts_search');
Route::get('/spareparts', [SparePartController::class, 'showspareparts'])->name('spareparts');
Route::get('/sparepart/{id}', [SparePartController::class, 'sparepart'])->name('sparepart');
Route::get('/seller/{user}', [PagesController::class, 'seller'])->name('seller.show');






Route :: get ('carhire',  [PagesController::class, 'carhire'])->name('carhire');
Route :: get ('carhirelist',  [PagesController::class, 'carhirelist'])->name('carhirelist');
Route :: get ('showcarhire/{listing}/{vehicle}',  [PagesController::class, 'showcarhire'])->name('showcarhire');

Route::get('/login/google', [App\Http\Controllers\Auth\LoginController::class, 'redirectToGoogle'])->name('login.google');
Route::get('/login/google/callback', [App\Http\Controllers\Auth\LoginController::class, 'handleGoogleCallback']);




Auth::routes();

Route::group(['middleware' => ['auth:web', 'admin', 'submit.once'], 'prefix' => 'admin', 'as' => 'admin.'], function () {
    Route::get ('/dashboard',  [AdminController::class, 'dashboard'])->name('dashboard');
    Route::resource('category', CategoryController::class);
    Route::put('package/{package}/toggle', [PackageController::class, 'toggle'])->name('package.toggle');
    Route::resource('package', PackageController::class);
    Route::resource('carmake', CarmakeController::class);
    Route::resource('carmodel', CarmodelController::class);
    Route::resource('city', CityController::class);
    Route::resource('county', CountyController::class);
    Route::put('user/{user}/block', [AlluserController::class, 'block'])->name('user.block');
    Route::resource('user', AlluserController::class);
    Route::resource('role', RoleController::class);
    Route::resource('permission', PermissionController::class);
    Route::get ('listing',  [AdminListingController::class, 'index'])->name('listing.index');
    Route::get ('edit_listing/{listing}',  [AdminListingController::class, 'edit'])->name('listing.edit');
    Route::put ('update_listing/{listing}',  [AdminListingController::class, 'update'])->name('listing.update');
    Route::get ('vehicle',  [AdminListingController::class, 'vehicles'])->name('listing.vehicles');
    Route::get ('carhirelist',  [AdminListingController::class, 'carhirelist'])->name('listing.carhirelist');
    Route::get ('invoice',  [AdminInvoiceController::class, 'index'])->name('invoice.index');
    Route::get ('invoice_edit/{invoice}',  [AdminInvoiceController::class, 'invoice_edit'])->name('invoice.invoice_edit');
    Route::put ('invoice_update/{invoice}',  [AdminInvoiceController::class, 'invoice_update'])->name('invoice.invoice_update');


});

Route::group(['middleware' => ['auth:web', 'submit.once'], 'prefix' => 'user', 'as' => 'user.'], function () {
    Route::get('saved-searches', [SavedSearchController::class, 'index'])->name('saved_searches.index');
    Route::post('saved-searches', [SavedSearchController::class, 'store'])->name('saved_searches.store');
    Route::delete('saved-searches/{savedSearch}', [SavedSearchController::class, 'destroy'])->name('saved_searches.destroy');
    Route :: get ('archived_list',  [ListingController::class, 'archived_list'])->name('archived_list');
    Route :: get ('favourite_list',  [ListingController::class, 'showFavoriteVehicles'])->name('favourite_list');
    Route :: get ('my_list',  [ListingController::class, 'my_list'])->name('my_list');
    Route :: get ('pending_list',  [ListingController::class, 'pending_list'])->name('pending_list');
    Route :: post ('garages',  [GarageController::class, 'store_garage'])->name('garages');
    Route :: get ('garage_create',  [GarageController::class, 'create_garage'])->name('garage_create');
    Route :: get ('mygarages',  [GarageController::class, 'mygarages'])->name('mygarages');

    Route :: get ('new_listing',  [ListingController::class, 'new_listing'])->name('new_listing');
    Route :: get ('index_vehiclesale',  [ListingController::class, 'index_vehiclesale'])->name('index_vehiclesale');
    Route :: get ('create_vehiclesale',  [ListingController::class, 'create_vehiclesale'])->name('create_vehiclesale');
    Route :: post ('store_vehiclesale',  [ListingController::class, 'store_vehiclesale'])->name('store_vehiclesale');
    Route :: get ('edit_vehiclesale/{listing}/{vehicle}',  [ListingController::class, 'edit_vehiclesale'])->name('edit_vehiclesale');
    Route :: put ('update_vehiclesale/{listing}/{vehicle}',  [ListingController::class, 'update_vehiclesale'])->name('update_vehiclesale');
    Route :: get ('show_vehiclesale/{listing}/{vehicle}',  [ListingController::class, 'show_vehiclesale'])->name('show_vehiclesale');
    Route :: delete ('delete_vehiclesale/{listing}/{vehicle}',  [ListingController::class, 'delete_vehiclesale'])->name('delete_vehiclesale');
    Route::post('listing/{listing}/quick-action', [ListingController::class, 'quickAction'])->name('listing.quick_action');
    Route::post('/add-to-favorites', [PagesController::class, 'addToFavorites'])->name('addtofavourites');
    Route::post('favorites/remove', [PagesController::class, 'removeFromFavorites'])->name('favorites.remove');



    Route :: get ('category',  [ListingController::class, 'category'])->name('category');
    Route :: get ('model',  [ListingController::class, 'model'])->name('model');
    
    Route :: get ('invoice/{listing}/{vehicle}',  [ListingController::class, 'invoice'])->name('invoice')->whereNumber(['listing', 'vehicle']);


    Route :: get ('carhire',  [ListingController::class, 'index_carhire'])->name('index_carhire');
    Route :: get ('create_carhire',  [ListingController::class, 'create_carhire'])->name('create_carhire');
    Route :: post ('store_carhire',  [ListingController::class, 'store_carhire'])->name('store_carhire');
    Route :: get ('edit_carhire/{listing}/{vehicle}',  [ListingController::class, 'edit_carhire'])->name('edit_carhire');
    Route :: put ('update_carhire/{listing}/{vehicle}',  [ListingController::class, 'update_carhire'])->name('update_carhire');
    Route :: get ('show_carhire/{listing}/{vehicle}',  [ListingController::class, 'show_carhire'])->name('show_carhire');
    Route :: delete ('delete_carhire/{listing}/{vehicle}',  [ListingController::class, 'delete_carhire'])->name('delete_carhire');

    Route :: get ('active_list',  [ListingController::class, 'active_list'])->name('active_list');
    Route :: get ('sold_list',  [ListingController::class, 'sold_list'])->name('sold_list');
    Route :: get ('expired_list',  [ListingController::class, 'expired_list'])->name('expired_list');
    Route :: get ('archived_list',  [ListingController::class, 'archived_list'])->name('archived_list');

    Route :: get ('vehicleparts',  [ListingController::class, 'index_vehicleparts'])->name('index_vehicleparts');

    Route :: get ('packages/{listing}',  [ListingController::class, 'packages'])->name('packages');
    Route :: post ('packageupdate/{listing}',  [ListingController::class, 'packageupdate'])->name('packageupdate');
    Route :: get ('checkout',  [ListingController::class, 'checkout'])->name('checkout');
    Route :: post ('post_invoice',  [ListingController::class, 'post_invoice'])->name('post_invoice');
    Route::post('invoice/{invoice}/pay', [TumaPaymentController::class, 'store'])->name('invoice.pay');
    Route::get('invoice/{invoice}/payment-status', [TumaPaymentController::class, 'status'])->name('invoice.payment_status');
    Route :: get ('carevent',  [CareventController::class, 'index'])->name('carevent');
    Route :: get ('index_carevent',  [ListingController::class, 'userevent'])->name('userevent');
    Route::get('/spareparts/create', [SparePartController::class, 'create'])->name('sparepartscreate');
    Route::post('/spareparts', [SparePartController::class, 'store'])->name('sparepartsstore');
    Route::get('/myspareparts', [SparePartController::class, 'myspareparts'])->name('myspareparts');
    Route::get('/spareparts/{sparePart}/edit', [SparePartController::class, 'edit'])->name('sparepartsedit');
    Route::put('/spareparts/{sparePart}', [SparePartController::class, 'update'])->name('sparepartsupdate');
    Route::delete('/spareparts/{sparePart}', [SparePartController::class, 'destroy'])->name('sparepartsdestroy');

    
    Route :: get ('create_carevent',  [CareventController::class, 'create_carevent'])->name('create_carevent');
    Route :: post ('store_carevent',  [CareventController::class, 'store_carevent'])->name('store_carevent');
    Route :: get ('edit_carevent/{carevent}',  [CareventController::class, 'edit_carevent'])->name('edit_carevent');
    Route :: put ('update_carevent/{carevent}',  [CareventController::class, 'update_carevent'])->name('update_carevent');
    Route :: delete ('delete_carevent/{carevent}',  [CareventController::class, 'delete_carevent'])->name('delete_carevent');

    Route::resource('invoice', InvoiceController::class);
    Route :: get ('generated_invoice',  [InvoiceController::class, 'generated_invoice'])->name('generated_invoice');
    Route :: get ('generatePDF/{invoice}',  [InvoiceController::class, 'generatePDF'])->name('generatePDF');


    Route::resource('payment', PaymentController::class);
    Route::post('/v1/mpesatest/stk/push', [MpesaSTKPUSHController::class, 'STKPush']);
    Route::post('v1/confirm', [MpesaSTKPUSHController::class, 'STKConfirm'])->name('mpesa.confirm');
    // Route::post('register-urls', [MPESAC2BController::class, 'registerURLS']);
    // Route::post('validation', [MPESAC2BController::class, 'validation'])->name('c2b.validate');
    // Route::post('confirmation', [MPESAC2BController::class, 'confirmation'])->name('c2b.confirm');





});
Route::group(['middleware' => ['auth:web'], 'prefix' => 'user', 'as' => 'user.'], function () {
    Route :: get ('user_profile/{user}',  [UserController::class, 'user_profile'])->name('user_profile');
    Route :: put ('update_user/{user}',  [UserController::class, 'update_user'])->name('update_user');
    Route::get('/user/favorites', [UserController::class, 'favorites'])->name('user.favorites');

});

Route::group(['middleware' => ['auth:web', 'admin']], function () {
    Route::get('user/export', [ListingController::class, 'export'])->name('export');
    Route::get('user/exportpackage', [ListingController::class, 'exportpackage'])->name('exportpackage');
});

Route::middleware(['signed:relative', 'throttle:30,1'])->group(function () {
    Route::get('/email/availability/{listing}', [EmailActionController::class, 'availability'])->name('email.availability');
    Route::post('/email/availability/{listing}', [EmailActionController::class, 'answerAvailability']);
    Route::get('/email/unsubscribe/{user}', [EmailActionController::class, 'unsubscribe'])->name('email.unsubscribe');
    Route::post('/email/unsubscribe/{user}', [EmailActionController::class, 'confirmUnsubscribe']);
});

Route::get('/share-preview/{directory}/{file}', SharePreviewController::class)
    ->where(['directory' => 'photos|garages', 'file' => '[^/]+'])
    ->name('share.preview');

Route::post('/webhook/tuma', TumaWebhookController::class);
