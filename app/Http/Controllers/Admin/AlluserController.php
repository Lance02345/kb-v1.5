<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $roles = $this->assignableRoles()->get();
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
        abort_if(Gate::denies('user-create'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $roles = $this->requestedRoles($request);

        $validatedData = $this->validate($request, [
            'name' => 'required|max:255',
            'email' => 'required|unique:users|email|max:255',
            'password' => 'required|between:8,255|confirmed',
            'password_confirmation' => 'required',
            'phone_number' => 'required',
        ]);
       
        $user = User::create($validatedData);
        $user->roles()->sync($roles);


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
        abort_if($user->is_superadmin && !auth()->user()->is_superadmin, Response::HTTP_FORBIDDEN, 'Only a superadmin can edit a superadmin.');
        $roles = $this->assignableRoles()->pluck('title', 'id');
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
        abort_if(Gate::denies('user-edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        abort_if($user->is_superadmin && !auth()->user()->is_superadmin, Response::HTTP_FORBIDDEN, 'Only a superadmin can edit a superadmin.');
        $roles = $this->requestedRoles($request);
        $validatedData = $this->validate($request, ['name' => 'required|max:255']);

        // Otherwise the last superadmin could lock everyone out.
        if ($user->is_superadmin && $user->is(auth()->user()) && !in_array(Role::SUPERADMIN, $roles, true)) {
            throw ValidationException::withMessages(['role' => 'You cannot remove your own superadmin role.']);
        }
       
   
        $user->update($validatedData);
        $user->roles()->sync($roles);
    
      return redirect() -> route('admin.user.index')->with('success','Updated Successfully');
    }

    private function assignableRoles()
    {
        return Role::query()->when(!auth()->user()->is_superadmin, fn ($query) => $query->where('id', '!=', Role::SUPERADMIN));
    }

    /**
     * The create form sends one role and the edit form sends a list.
     *
     * @return int[]
     */
    private function requestedRoles(Request $request): array
    {
        $request->merge(['role' => array_values((array) $request->input('role'))]);
        $request->validate([
            'role' => 'required|array',
            'role.*' => ['required', 'integer', Rule::in($this->assignableRoles()->pluck('id'))],
        ], ['role.*.in' => 'You cannot give this role.']);

        return array_map('intval', $request->input('role'));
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
