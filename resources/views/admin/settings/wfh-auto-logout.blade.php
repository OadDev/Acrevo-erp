<x-app-layout>
    <x-slot name="header">
        <x-page-header title="WFH Auto-Logout" subtitle="Automatically log out WFH employees (and any other role you choose below) after a period of mouse/keyboard inactivity." />
    </x-slot>

    <x-card class="max-w-xl">
        <form method="POST" action="{{ route('admin.settings.wfh-auto-logout.update') }}">
            @csrf
            @method('PUT')
            <div class="space-y-4">
                <div>
                    <x-input-label for="idle_minutes" value="Idle Minutes Before Logout" />
                    <x-text-input id="idle_minutes" type="number" min="2" max="120" name="idle_minutes" class="mt-1 block w-full" value="{{ old('idle_minutes', $settings['idle_minutes']) }}" required />
                    <p class="mt-1 text-xs text-gray-400">A warning is shown 1 minute before this - e.g. 10 means the warning appears after 9 minutes idle, and logout happens at 10 if there's still no activity.</p>
                    <x-input-error :messages="$errors->get('idle_minutes')" class="mt-1" />
                </div>

                <div>
                    <x-input-label value="Also Apply To These Roles" />
                    <p class="mt-1 text-xs text-gray-400">Always applies to any employee marked as WFH (set on their Employee record) and to anyone given individual WFH for a set number of days @can('wfh_users.manage')(<a href="{{ route('admin.wfh-users.index') }}" class="text-indigo-600 hover:underline">WFH - Individual Users</a>)@endcan. Tick any role here to extend it to everyone in that role too.</p>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($roles as $role)
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" name="extra_roles[]" value="{{ $role }}" @checked(in_array($role, old('extra_roles', $settings['extra_roles']), true))>
                                {{ $role }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="mt-6 flex justify-end">
                <x-primary-button>Save</x-primary-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
