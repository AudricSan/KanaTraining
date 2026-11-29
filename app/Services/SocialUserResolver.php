<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialUser;

/** Trouve ou crée l'utilisateur correspondant à une identité OAuth (D14). */
class SocialUserResolver
{
    public function resolve(string $provider, SocialUser $socialUser): User
    {
        $providerId = (string) $socialUser->getId();

        $account = SocialAccount::with('user')
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first();
        if ($account) {
            return $account->user;
        }

        return DB::transaction(function () use ($provider, $providerId, $socialUser) {
            $email = $socialUser->getEmail();
            $verified = filled($email) && $this->emailIsVerified($provider, $socialUser);
            $email = $verified ? strtolower($email) : null;

            // Rattachement uniquement si le fournisseur garantit l'e-mail.
            $user = $email !== null ? User::where('email', $email)->first() : null;

            $user ??= User::create([
                'name' => $socialUser->getName() ?: $socialUser->getNickname() ?: 'Apprenant',
                'email' => $email,
            ]);

            $user->socialAccounts()->create(['provider' => $provider, 'provider_id' => $providerId]);

            return $user;
        });
    }

    private function emailIsVerified(string $provider, SocialUser $socialUser): bool
    {
        $raw = $socialUser instanceof AbstractUser ? $socialUser->getRaw() : [];

        return match ($provider) {
            'google' => ($raw['email_verified'] ?? false) === true,
            'discord' => ($raw['verified'] ?? false) === true,
            'twitch' => true, // Twitch ne renvoie que des e-mails vérifiés
            default => false,
        };
    }
}
