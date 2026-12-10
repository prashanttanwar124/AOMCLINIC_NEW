<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'clinic_name',
    'tagline',
    'doctor_name',
    'doctor_qualifications',
    'doctor_title',
    'doctor_registration_no',
    'clinic_registration_no',
    'address',
    'phone',
    'email',
    'logo_path',
    'terms_and_conditions',
    'privacy_policy',
    'legal_updated_at',
])]
class ClinicSetting extends Model
{
    public const DEFAULT_TAGLINE = 'Healing Consciously';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tagline' => self::DEFAULT_TAGLINE,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legal_updated_at' => 'datetime',
        ];
    }

    /**
     * Get the current settings record.
     */
    public static function current(): self
    {
        return static::query()->latest('id')->first() ?? new self;
    }

    /**
     * Get the clinic tagline, falling back to the default tagline when empty.
     */
    public function resolvedTagline(): string
    {
        $tagline = trim((string) ($this->tagline ?? ''));

        return $tagline !== '' ? $tagline : self::DEFAULT_TAGLINE;
    }

    /**
     * Get the resolved display name for the clinic.
     */
    public function resolvedClinicName(): string
    {
        $name = trim((string) ($this->clinic_name ?? ''));

        return $name !== '' ? $name : (string) config('app.name', 'AOM Clinic');
    }

    /**
     * Get the root-relative public URL for the clinic logo.
     */
    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return '/storage/'.ltrim($this->logo_path, '/');
    }

    /**
     * Get the clinic's Terms & Conditions, falling back to the project-tailored default template.
     */
    public function resolvedTermsAndConditions(): string
    {
        $custom = trim((string) ($this->terms_and_conditions ?? ''));

        return $custom !== '' ? $custom : $this->defaultTermsAndConditions();
    }

    /**
     * Get the clinic's Privacy Policy, falling back to the project-tailored default template.
     */
    public function resolvedPrivacyPolicy(): string
    {
        $custom = trim((string) ($this->privacy_policy ?? ''));

        return $custom !== '' ? $custom : $this->defaultPrivacyPolicy();
    }

    /**
     * Generate tailored default Terms & Conditions for this clinic and patient portal.
     */
    public function defaultTermsAndConditions(): string
    {
        $clinicName = $this->resolvedClinicName();
        $contactLines = $this->formattedContactBullets();

        return <<<TEXT
Welcome to the {$clinicName} Patient Portal. By registering as a patient at the clinic, signing into the portal, booking an appointment, or requesting medicines for yourself or a family dependent, you agree to these Terms & Conditions.

## 1. Portal Access & Patient Registration
- Patient portal accounts are created and verified by {$clinicName} staff at the clinic desk to ensure accurate clinical records.
- You are responsible for keeping your registered phone number, email address, and password confidential.
- If you forget your password, account recovery is verified via a one-time SMS OTP sent to your registered mobile number.
- Please inform the clinic reception promptly if your phone number, delivery address, or personal details change.

## 2. Appointments & Live Token Queue
- Online appointment bookings are available for open Morning and Evening clinic sessions within the configured booking window and token capacity.
- Assigned token numbers represent your estimated turn in the clinic queue. Actual consultation times may vary due to medical priorities, walk-in emergencies, or patients placed on hold.
- You may reschedule or cancel an upcoming appointment through the portal only before the session booking cutoff time.
- Only one active upcoming appointment is permitted per patient at a time so queue slots remain fair for all patients.

## 3. Family & Dependent Accounts
- Primary account holders may book appointments, track live queue updates, and request medicines on behalf of linked family dependents.
- By managing a dependent's profile, you confirm that you have the authority to share their symptoms, view their prescriptions, and collect or receive their medicines.

## 4. Medicine Bookings, Refills & Courier Delivery
- Patients may request repeat ongoing medicines or submit new complaints for clinic pickup or courier delivery.
- Every medicine request is reviewed by the consulting doctor against your past visit history, complaints, and prescriptions before medicines are packed or dispensed.
- Only one active medicine booking may be placed per patient at a time. You may cancel a medicine booking while its status is Pending; once marked Ready, Dispatched, or Completed by the clinic, cancellation is no longer available online.
- For courier deliveries, you are responsible for providing a complete and accurate delivery address and phone number. Delivery timelines depend on the third-party courier service.

## 5. Medical & Clinical Disclaimer
- The {$clinicName} Patient Portal is designed for appointment scheduling, live queue visibility, medicine refill requests, and access to clinic records.
- Portal features and medicine refill requests are not intended for medical emergencies. In case of an acute or life-threatening emergency, please visit the nearest hospital or call emergency services immediately.
- Always follow the dosage, medication instructions, and follow-up dates provided by your consulting doctor.

## 6. Consultation Fees, Billing & Receipts
- Applicable consultation fees, medicine charges, medical certificate fees, and courier charges are determined by the clinic and recorded via accepted payment methods (Cash, UPI, Net Banking, Balance, or Not Applicable where waived).
- Any unpaid balance remains payable at clinic pickup, delivery, or your next visit. Printed or digital clinic receipts serve as your payment record.

## 7. Acceptable Use & Policy Updates
- You agree not to misuse the booking system, create duplicate or fraudulent requests, or attempt unauthorized access to any other patient's records.
- {$clinicName} may update these Terms & Conditions from time to time. Continued use of the portal after updates constitutes acceptance of the revised terms.

## 8. Contact Us
If you have questions about these Terms & Conditions, please contact {$clinicName}:
{$contactLines}
TEXT;
    }

    /**
     * Generate a tailored default Privacy Policy for this clinic and patient portal.
     */
    public function defaultPrivacyPolicy(): string
    {
        $clinicName = $this->resolvedClinicName();
        $contactLines = $this->formattedContactBullets();

        return <<<TEXT
{$clinicName} respects your privacy and is committed to protecting the personal and medical information you share with us at the clinic and through the Patient Portal. By registering as a patient or logging into the portal, you agree to the practices described in this Privacy Policy.

## 1. Personal & Family Information We Collect
- Identity and contact details: full name, mobile number (with country code), email address, date of birth, age, gender, marital status, city, and residential or delivery address.
- Family relationships: links between a primary account holder and registered family dependents so households can manage appointments and medicine requests together.
- Account credentials: securely hashed passwords and login session records used to keep your portal account protected.

## 2. Health & Clinical Information
- Visit details: appointment dates, sessions, token numbers, reason for visit, chief and associated complaints, past medical history, and family medical history recorded during consultations.
- Vitals and clinical notes: temperature, blood pressure, weight, pulse rate, SpO2, medical history checklist items, diagnosis, treatment plans, prescribed medicines, dosage instructions, and follow-up dates.
- Service records: medicine booking requests, courier parcel delivery details, payment records, receipts, and issued medical certificates.

## 3. How We Use Your Information
- To register and maintain accurate longitudinal patient medical records for safe homeopathic care.
- To schedule Morning and Evening consultation tokens and display anonymized live queue progress.
- To allow our doctor and clinic staff to review past medicines, visits, and complaints before dispensing refills or packing courier orders.
- To send SMS follow-up reminders and one-time password (OTP) verification codes for password resets.
- To generate billing receipts, track pending balances, and issue requested medical certificates.

## 4. Data Security & Access Control
- Passwords are stored using one-way cryptographic hashing and are never visible in plain text.
- Access to clinical records inside the clinic workspace is restricted to authorized staff through role-based permissions.
- Live queue displays and real-time status updates are designed to minimize personal data exposure outside authenticated sessions.

## 5. Information Sharing
- We do not sell, rent, or trade your personal or health data to advertisers or third-party marketers.
- Information is shared only when strictly necessary to provide your care, such as sending your mobile number to our SMS gateway for OTP/reminder delivery, or sharing your name, phone number, and delivery address with courier partners when you choose Courier Delivery for medicines.
- We may disclose records only if required by applicable law or regulatory health authorities.

## 6. Data Retention & Your Rights
- Clinical records, prescriptions, and billing history are retained as needed for ongoing continuity of care and applicable medical recordkeeping standards.
- You may request corrections or updates to your contact details, address, or dependent information at the clinic reception desk at any time.

## 7. Updates to This Privacy Policy
- {$clinicName} may update this Privacy Policy periodically to reflect improvements in clinic services or legal requirements. The latest version is always available on the Patient Portal login page and at the clinic.

## 8. Contact Us
For privacy questions or requests regarding your patient records, please contact {$clinicName}:
{$contactLines}
TEXT;
    }

    /**
     * Build contact bullet points dynamically from clinic settings.
     */
    private function formattedContactBullets(): string
    {
        $lines = [];

        $lines[] = '- Clinic: '.$this->resolvedClinicName();

        if (filled($this->doctor_name)) {
            $doctorLine = trim((string) $this->doctor_name);
            if (filled($this->doctor_qualifications)) {
                $doctorLine .= ', '.trim((string) $this->doctor_qualifications);
            }
            $lines[] = '- Consulting Doctor: '.$doctorLine;
        }

        if (filled($this->phone)) {
            $lines[] = '- Phone: '.trim((string) $this->phone);
        }

        if (filled($this->email)) {
            $lines[] = '- Email: '.trim((string) $this->email);
        }

        if (filled($this->address)) {
            $lines[] = '- Address: '.trim((string) $this->address);
        }

        return implode("\n", $lines);
    }
}
