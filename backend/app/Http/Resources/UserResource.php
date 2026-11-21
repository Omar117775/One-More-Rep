<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => Iso::at($this->email_verified_at),
            'is_active' => $this->is_active,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'last_login_at' => Iso::at($this->last_login_at),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'coach_profile' => $this->whenLoaded('coachProfile', fn () => $this->coachProfile),
            'trainee_profile' => $this->whenLoaded('traineeProfile', fn () => $this->traineeProfile),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
