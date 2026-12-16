<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PDF;
class InvoiceController extends Controller
{
    private function authorizeInvoice(Invoice $invoice): void
    {
        abort_unless((int) $invoice->user_id === (int) Auth::id(), 403);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $arr['invoices'] = Invoice::where('user_id', Auth::id())->latest('id')->get();

        return view ('user.invoice_list')->with ($arr);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function show(Invoice $invoice)
    {
        $this->authorizeInvoice($invoice);

        $arr['invoice'] = $invoice;

        return view('user.show_invoice')->with($arr);
    }

    public function generated_invoice(Invoice $invoice) 
    {
        $this->authorizeInvoice($invoice);

        $data = ['invoice' => $invoice];
        $pdf = Pdf::loadView('user.invoice_pdf', $data);
        return $pdf->download('invoice.pdf');
    }
    
    public function generatePDF(Invoice $invoice)
    {
        $this->authorizeInvoice($invoice);

        $data = ['invoice' => $invoice];

        $pdf = PDF::loadView('user.invoice_pdf', $data);
     
        return $pdf->download('invoice-' . $invoice->id . '.pdf');
    }



    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function edit(Invoice $invoice)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Invoice $invoice)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function destroy(Invoice $invoice)
    {
        //
    }
    
}
