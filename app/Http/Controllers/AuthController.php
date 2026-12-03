<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\User;
// use App\Traits\ApiResponser;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
// use Validator;
use Cookie;
class AuthController extends Controller
{
    // use ApiResponser;
    
    public function register(Request $request){
        
        $validator=Validator::make($request->all(),[
            'name'=>'bail|required|string|max:255',
            'email'=>'bail|required|string|email|max:255|unique:users,email',
            'password'=>'required|string|min:6|max:100|same:confirm_password',
            'confirm_password'=>'required|string|min:6|max:100'
        ],[
            'required'=>':attribute belum diinputkan',
            'max'=>':attribute tidak boleh lebih dari :max karakter',
            'email'=>'email tidak valid',
            'unique'=>':attribute :input sudah digunakan',
            'min'=>':attribute minimal :min karakter',
            'same'=>':attribute tidak sama'
        ]);
        if($validator->fails()){
            return response([
                "message"=>$validator->errors()->first()
            ],400);
        }
        $user=User::create([
            'name'=>$request->name,
            'email'=>$request->email,
            'password'=>Hash::make($request->password),
        ]);
        
        return response([
            "message"=>"Register success"
        ],200);
    }
    
    public function login(Request $request){
        $validator=Validator::make($request->all(),[
            'email'=>'bail|required|string|email|max:255',
            'password'=>'required|string|min:6|max:100'
        ],[
            'required'=>':attribute harus diinputkan',
            'max'=>':attribute tidak boleh lebih dari :max karakter',
            'email'=>'email tidak valid',
            'min'=>':attribute minimal :min karakter'
        ]);
        if($validator->fails()){
            return response([
                "message"=>$validator->errors()->first()
            ],400);
        }
        if(!Auth::attempt($request->only('email','password'))){
            return response([
                "message"=>'Email atau password salah'
            ],401);;
        }
        $user=Auth::user();
        $token=$user->createToken('auth_token')->plainTextToken;
        $cookie=cookie(
            'token-jwt',
            $token,
            60*24*7,
            '/',
            null,
            (bool) config('session.secure', false),
            true,
            false,
            'lax'
        );
        return response([
            "message"=>"Login success",
            "token"=>$token
        ],200)->withCookie($cookie);
    }
    
    public function updateProfile(Request $request){
        $user=$request->user();

        $validator=Validator::make($request->all(),[
            'name'=>'bail|required|string|max:255',
            'email'=>[
                'bail',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users','email')->ignore($user->id),
            ],
        ],[
            'required'=>':attribute belum diinputkan',
            'max'=>':attribute tidak boleh lebih dari :max karakter',
            'email'=>'email tidak valid',
            'unique'=>':attribute :input sudah digunakan',
        ],[
            'name'=>'nama',
            'email'=>'email',
        ]);
        if($validator->fails()){
            return response([
                "message"=>$validator->errors()->first()
            ],400);
        }

        $user->name=$request->name;
        $user->email=$request->email;
        $user->save();

        return response([
            "message"=>"Profile berhasil diupdate",
            "data"=>$user
        ],200);
    }

    public function updatePassword(Request $request){
        $user=$request->user();

        $validator=Validator::make($request->all(),[
            'current_password'=>'bail|required|string|max:100',
            'password'=>'bail|required|string|min:6|max:100|same:confirm_password|different:current_password',
            'confirm_password'=>'bail|required|string|min:6|max:100',
        ],[
            'required'=>':attribute belum diinputkan',
            'max'=>':attribute tidak boleh lebih dari :max karakter',
            'min'=>':attribute minimal :min karakter',
            'same'=>'Password dan konfirmasi password tidak sama',
            'different'=>'Password baru harus berbeda dari password saat ini',
        ],[
            'current_password'=>'password saat ini',
            'password'=>'password baru',
            'confirm_password'=>'konfirmasi password',
        ]);
        if($validator->fails()){
            return response([
                "message"=>$validator->errors()->first()
            ],400);
        }

        if(!Hash::check($request->current_password,$user->password)){
            return response([
                "message"=>"Password saat ini salah"
            ],400);
        }

        $user->password=Hash::make($request->password);
        $user->save();

        // Keep the token that is being used right now, but revoke tokens from
        // other devices/sessions after a password change.
        $currentToken=$request->user()->currentAccessToken();
        if($currentToken instanceof PersonalAccessToken){
            $user->tokens()->where('id','!=',$currentToken->id)->delete();
        }

        return response([
            "message"=>"Password berhasil diubah"
        ],200);
    }

    public function logout(){
        auth()->user()->tokens()->delete();
        $cookie=Cookie::forget('token-jwt');
        return response([
            'message'=>'Logout success'
        ],200)->withCookie($cookie);
    }
}
