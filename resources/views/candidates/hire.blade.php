<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Hire Candidate" :subtitle="$candidate->name" />
    </x-slot>

    <x-card class="max-w-3xl" x-data="{ hireAs: '{{ old('hire_as', 'worker') }}' }">
        <form method="POST" action="{{ route('candidates.hire', $candidate) }}">
            @csrf

            <div class="mb-5">
                <x-input-label value="Hire As" />
                <div class="mt-1 flex gap-4 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="hire_as" value="worker" x-model="hireAs" @checked(old('hire_as', 'worker') === 'worker')>
                        Worker (no ERP login)
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="hire_as" value="erp_user" x-model="hireAs" @checked(old('hire_as') === 'erp_user')>
                        ERP User (creates a login)
                    </label>
                </div>
                <x-input-error :messages="$errors->get('hire_as')" class="mt-1" />
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="name" value="Full Name" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full" value="{{ old('name', $candidate->name) }}" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="designation" value="Designation" />
                    <x-text-input id="designation" name="designation" class="mt-1 block w-full" value="{{ old('designation', $candidate->position_applied) }}" />
                </div>

                <div>
                    <x-input-label for="phone" value="Phone" />
                    <x-text-input id="phone" name="phone" class="mt-1 block w-full" value="{{ old('phone', $candidate->phone) }}" />
                </div>

                <div>
                    <x-input-label for="email" value="Email" />
                    <x-text-input id="email" type="email" name="email" class="mt-1 block w-full" value="{{ old('email', $candidate->email) }}" :required="old('hire_as') === 'erp_user'" x-bind:required="hireAs === 'erp_user'" />
                    <p class="mt-1 text-xs text-gray-400" x-show="hireAs === 'erp_user'" x-cloak>Required - this becomes the login email. A temporary password is generated and shown once the account is created.</p>
                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                </div>

                <div x-show="hireAs === 'erp_user'" x-cloak>
                    <x-input-label for="role" value="ERP Role" />
                    <x-select-input id="role" name="role" class="mt-1 block w-full">
                        <option value="">—</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}" @selected(old('role') === $role->name)>{{ $role->name }}</option>
                        @endforeach
                    </x-select-input>
                    <x-input-error :messages="$errors->get('role')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="department_id" value="Department" />
                    <x-select-input id="department_id" name="department_id" class="mt-1 block w-full">
                        <option value="">—</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $candidate->department_id) == $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div>
                    <x-input-label for="employment_type" value="Employment Type" />
                    <x-select-input id="employment_type" name="employment_type" class="mt-1 block w-full">
                        @foreach (['permanent' => 'Permanent', 'contract' => 'Contract', 'daily_wage' => 'Daily Wage'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('employment_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div>
                    <x-input-label for="joining_date" value="Joining Date" />
                    <x-text-input id="joining_date" type="date" name="joining_date" class="mt-1 block w-full" value="{{ old('joining_date', now()->format('Y-m-d')) }}" />
                </div>

                <div>
                    <x-input-label for="salary_type" value="Salary Type" />
                    <x-select-input id="salary_type" name="salary_type" class="mt-1 block w-full">
                        @foreach (['monthly' => 'Monthly', 'daily' => 'Daily', 'hourly' => 'Hourly'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('salary_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div>
                    <x-input-label for="salary_amount" value="Salary Amount" />
                    <x-text-input id="salary_amount" type="number" step="0.01" name="salary_amount" class="mt-1 block w-full" value="{{ old('salary_amount', $candidate->expected_salary) }}" />
                </div>

                <div>
                    <x-input-label for="qualification" value="Qualification" />
                    <x-text-input id="qualification" name="qualification" class="mt-1 block w-full" value="{{ old('qualification', $candidate->qualification) }}" />
                </div>

                <div class="sm:col-span-2">
                    <x-input-label for="experience_summary" value="Work Experience" />
                    <x-textarea-input id="experience_summary" name="experience_summary" rows="2" class="mt-1 block w-full">{{ old('experience_summary', $candidate->experience_summary) }}</x-textarea-input>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <x-link-button :href="route('candidates.show', $candidate)" variant="secondary">Cancel</x-link-button>
                <x-primary-button x-text="hireAs === 'erp_user' ? 'Hire as ERP User' : 'Hire as Worker'">Hire</x-primary-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
