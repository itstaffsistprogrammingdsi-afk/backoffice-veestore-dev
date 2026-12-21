<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAffiliatePointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('update settings-app-affiliate-points-inviter')
                || $user->can('update settings-app-affiliate-points-invitee'));
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
