<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;


class AlluserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        abort_if(Gate::denies('user-access'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $arr['users'] = User::all();
        return view ('admin.user.index') ->with($arr);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        abort_if(Gate::denies('user-create'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $roles = Role::all();
        return view('admin.user.create', compact('roles'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {

        $validatedData = $this->validate($request, [
            'name' => 'required|max:255',
            'email' => 'required|unique:users|email|max:255',
            'password' => 'required|between:8,255|confirmed',
            'password_confirmation' => 'required',
            'phone_number' => 'required',
            'role.*' => 'required',
            'role' => 'required',
            
        ]);
       
        $user = User::create($validatedData);
        $user->roles()->sync($request->input('role',[]));


      return redirect() -> route('admin.user.index')->with('success','Succesfully Added');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(User $user)
    {
        abort_if(Gate::denies('user-edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $roles = Role::all()->pluck('title', 'id');
        $user->load('roles');
        return view('admin.user.edit', compact('roles', 'user'));;

    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, User $user)
    {
        $validatedData = $this->validate($request, [
            'name' => 'required|max:255',
            'role.*' => 'required',
            'role' => 'required',
        ]);
       
   
        $user->update($validatedData);
        $user->roles()->sync($request->input('role',[]));
    
      return redirect() -> route('admin.user.index')->with('success','Updated Successfully');
    }

    /** The form says which state it wants, so an old tab can't undo someone else's change. */
    public function block(Request $request, User $user)
    {
        abort_if(Gate::denies('user-access'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $block = (bool) $request->validate(['blocked' => 'required|boolean'])['blocked'];
        $problem = match (true) {
            $user->is(auth()->user()) => 'You cannot block your own account.',
            $user->is_superadmin && !auth()->user()->is_superadmin => 'Only a superadmin can block or unblock a superadmin.',
            default => null,
        };

        if ($problem) {
            return redirect()->route('admin.user.index')->with('error', $problem);
        }

        $user->forceFill(['blocked_at' => $block ? ($user->blocked_at ?? now()) : null])->save();

        return redirect()->route('admin.user.index')->with('success', $block
            ? "{$user->name} is blocked. They cannot log in and their listings are hidden."
            : "{$user->name} is unblocked. They can log in and their listings are back.");
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        abort_if(Gate::denies('user-access'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $user = User::findOrFail($id);
        $problem = match (true) {
            $user->is(auth()->user()) => 'You cannot delete your own account.',
            $user->is_superadmin && !auth()->user()->is_superadmin => 'Only a superadmin can delete a superadmin.',
            !$user->delete() => "{$user->name} was not deleted, because they have listings or invoices.",
            default => null,
        };

        return redirect()->route('admin.user.index')->with($problem ? 'error' : 'success', $problem ?? "{$user->name} deleted.");
    }
}
