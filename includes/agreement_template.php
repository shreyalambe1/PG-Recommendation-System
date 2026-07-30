<?php

if (!function_exists('agreementTemplateValue')) {
    function agreementTemplateValue(array $data, string $key, string $fallback = '-'): string
    {
        $value = trim((string) ($data[$key] ?? ''));
        return $value !== '' ? $value : $fallback;
    }
}

if (!function_exists('agreementCacheBustedUrl')) {
    function agreementCacheBustedUrl(string $url, string $storedPath = ''): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/[?&]v=/', $url)) {
            return $url;
        }

        $storedPath = trim(str_replace('\\', '/', $storedPath), '/');
        $storedPath = preg_replace('#^uploads/#', '', $storedPath);
        $absolutePath = $storedPath !== '' ? dirname(__DIR__) . '/uploads/' . $storedPath : '';
        $version = $absolutePath !== '' && is_file($absolutePath) ? (string) filemtime($absolutePath) : (string) time();

        return $url . (strpos($url, '?') !== false ? '&' : '?') . 'v=' . rawurlencode($version);
    }
}

if (!function_exists('agreementTemplateLines')) {
    function agreementTemplateLines(array $data, string $key, array $defaults): array
    {
        $raw = trim((string) ($data[$key] ?? ''));
        if ($raw === '') {
            return $defaults;
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static fn($line): bool => $line !== ''));
        return $lines ?: $defaults;
    }
}

if (!function_exists('agreementRenderPaper')) {
    function agreementRenderPaper(array $data, array $options = []): string
    {
        $h = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $id = $h($options['id'] ?? 'agreement-paper');
        $class = trim('paper ' . (string) ($options['class'] ?? ''));
        $photoUrl = trim((string) ($data['photo_url'] ?? ''));
        $photoPath = trim((string) ($data['photo_path'] ?? ''));
        $signatureUrl = trim((string) ($data['signature_url'] ?? ''));
        $signaturePath = trim((string) ($data['signature_path'] ?? ''));

        $photoHtml = $photoUrl !== ''
            ? '<img src="' . $h(agreementCacheBustedUrl($photoUrl, $photoPath)) . '" alt="Passport Size Photo">'
            : '<div>Passport Size Photo<br><br>120x140</div>';
        $signatureHtml = $signatureUrl !== ''
            ? '<img src="' . $h(agreementCacheBustedUrl($signatureUrl, $signaturePath)) . '" alt="Guest Signature" style="max-width:180px;max-height:64px;object-fit:contain;display:block;margin-top:8px;">'
            : '___________________';
        $paymentTerms = agreementTemplateLines($data, 'payment_terms', [
            'Monthly rent must be paid on or before the agreed due date.',
            'Security deposit is refundable after adjustment of dues and damages.',
            'Accepted payment modes: Cash / UPI / Bank Transfer.'
        ]);
        $rules = agreementTemplateLines($data, 'rules', [
            'No illegal activity is permitted on the PG premises.',
            'Maintain discipline and avoid disturbance to other residents.',
            'Damage charges are applicable for property or fixture damage.',
            'Notice is required before vacating the accommodation.'
        ]);
        $stayConditions = agreementTemplateLines($data, 'stay_conditions', [
            'Minimum stay is 1 month unless otherwise agreed by the owner.',
            'Guest must follow PG timing, visitor, and common-area rules.'
        ]);
        $customClauses = agreementTemplateLines($data, 'custom_clauses', []);

        ob_start();
        ?>
        <article class="<?php echo $h($class); ?>" id="<?php echo $id; ?>">
            <div class="passport-photo"><?php echo $photoHtml; ?></div>
            <div class="paper-title">
                <h1>PG ACCOMMODATION AGREEMENT</h1>
                <p>Booking ID #<?php echo intval($data['booking_id'] ?? 0); ?></p>
            </div>

            <section class="section-block">
                <h4>1. PG DETAILS</h4>
                <div class="section-grid">
                    <div class="paper-item"><div class="small-label">PG Name</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'pg_name')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Owner Name</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'owner_name', 'Owner')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Contact Number</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'owner_phone')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Address</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'address')); ?></div></div>
                </div>
            </section>

            <section class="section-block">
                <h4>2. TENANT DETAILS</h4>
                <div class="section-grid">
                    <div class="paper-item"><div class="small-label">Guest Name</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'guest_name')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Contact Number</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'guest_phone')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Email</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'guest_email')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Aadhaar / ID</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'aadhaar')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Passport Photo</div><div class="small-value"><?php echo $photoUrl !== '' ? 'Attached' : 'Pending upload'; ?></div></div>
                </div>
            </section>

            <section class="section-block">
                <h4>3. ROOM DETAILS</h4>
                <div class="section-grid">
                    <div class="paper-item"><div class="small-label">Room Number</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'room_no')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Room Type</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'room_type', 'Sharing')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Total Beds</div><div class="small-value"><?php echo max(1, intval($data['total_beds'] ?? 1)); ?></div></div>
                    <div class="paper-item"><div class="small-label">Allocated Bed</div><div class="small-value"><?php echo max(1, intval($data['allocated_bed'] ?? 1)); ?></div></div>
                    <div class="paper-item"><div class="small-label">Price Per Room</div><div class="small-value">Rs. <?php echo number_format((float) ($data['price_per_room'] ?? 0), 2); ?></div></div>
                    <div class="paper-item"><div class="small-label">Price Per Bed</div><div class="small-value">Rs. <?php echo number_format((float) ($data['price_per_bed'] ?? 0), 2); ?></div></div>
                </div>
            </section>

            <section class="section-block">
                <h4>4. AGREEMENT DURATION</h4>
                <div class="section-grid">
                    <div class="paper-item"><div class="small-label">Check-in Date</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'check_in')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Check-out Date</div><div class="small-value"><?php echo $h(agreementTemplateValue($data, 'check_out')); ?></div></div>
                    <div class="paper-item"><div class="small-label">Minimum Stay</div><div class="small-value">1 month</div></div>
                </div>
            </section>

            <section class="section-block">
                <h4>5. PAYMENT TERMS</h4>
                <div class="section-grid">
                    <div class="paper-item"><div class="small-label">Monthly Rent</div><div class="small-value">Rs. <?php echo number_format((float) ($data['price_per_bed'] ?? 0), 2); ?></div></div>
                    <div class="paper-item"><div class="small-label">Security Deposit</div><div class="small-value">Rs. <?php echo number_format((float) ($data['deposit'] ?? 0), 2); ?></div></div>
                    <div class="paper-item"><div class="small-label">Payment Method</div><div class="small-value">Cash / UPI / Bank Transfer</div></div>
                </div>
                <ul class="rules-list mt-3">
                    <?php foreach ($paymentTerms as $term): ?>
                        <li><?php echo $h($term); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="section-block">
                <h4>6. RULES &amp; REGULATIONS</h4>
                <ul class="rules-list">
                    <?php foreach ($rules as $rule): ?>
                        <li><?php echo $h($rule); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="section-block">
                <h4>7. STAY CONDITIONS</h4>
                <ul class="rules-list">
                    <?php foreach ($stayConditions as $condition): ?>
                        <li><?php echo $h($condition); ?></li>
                    <?php endforeach; ?>
                    <?php foreach ($customClauses as $clause): ?>
                        <li><?php echo $h($clause); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="section-block">
                <h4>8. SIGNATURE SECTION</h4>
                <div class="sign-grid">
                    <div class="sign-box">Owner Signature __________________</div>
                    <div class="sign-box">Tenant Signature <?php echo $signatureHtml; ?></div>
                </div>
                <div class="sign-box mt-4" style="max-width:300px;">Date: ___________</div>
            </section>
        </article>
        <?php
        return trim((string) ob_get_clean());
    }
}
