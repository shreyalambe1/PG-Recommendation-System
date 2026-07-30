<?php
$addPgModalId = $addPgModalId ?? 'addPGModal';
$addPgAction = $addPgAction ?? 'actions/pg_action.php';
$addPgValues = $addPgValues ?? [];
$addPgFacilityValues = array_values(array_filter((array) ($addPgValues['facilities'] ?? [])));
$addPgGenderValue = $addPgValues['gender'] ?? 'Male';
$addPgFacilities = [
    'wifi' => 'WiFi',
    'ac' => 'AC',
    'cctv' => 'CCTV',
    'food' => 'Food'
];
?>

<style>
.form-section {
    background: #fff;
    border: 1px solid #e6e6e6;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 20px;
}

.section-title {
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 12px;
    padding-bottom: 6px;
    border-bottom: 1px solid #eee;
}

.check-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}
</style>

<div class="modal fade" id="<?php echo htmlspecialchars($addPgModalId); ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">

      <form method="POST" action="<?php echo htmlspecialchars($addPgAction); ?>" enctype="multipart/form-data">

        <!-- HEADER -->
        <div class="modal-header">
          <div>
            <h5 class="modal-title mb-1">Add PG</h5>
            <div class="text-muted small">Create a new PG listing without leaving this page.</div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <!-- BODY -->
        <div class="modal-body">

          <div class="row g-3">

            <div class="col-md-6">
              <label class="form-label">PG Name</label>
              <input type="text" name="pg_name" class="form-control"
                value="<?php echo htmlspecialchars($addPgValues['pg_name'] ?? ''); ?>" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Contact Number</label>
              <input type="tel" name="contact_number" class="form-control"
                value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>" required>
            </div>

            <div class="col-md-2">
              <label class="form-label">Price</label>
              <input type="number" name="price" class="form-control"
                value="<?php echo htmlspecialchars($addPgValues['price'] ?? ''); ?>" required>
            </div>

            <div class="col-md-4">
              <label class="form-label">Deposit</label>
              <input type="number" name="deposit" class="form-control"
                value="<?php echo htmlspecialchars($_POST['deposit'] ?? ''); ?>">
            </div>

            <div class="col-md-4">
              <label class="form-label">Gender</label>
              <select name="gender" class="form-select">
                <?php foreach (['Male','Female','Other','Both'] as $type): ?>
                  <option value="<?php echo $type; ?>" <?php if ($addPgGenderValue === $type) echo 'selected'; ?>>
                    <?php echo $type; ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- LOCATION -->
            <div class="col-12">
              <div class="form-section">
                <div class="section-title">PG Location</div>

                <div class="row g-3">

                  <div class="col-md-4">
                    <label class="form-label">City</label>
                    <input type="text" id="pg_city" name="city" class="form-control"
                      value="<?php echo htmlspecialchars($addPgValues['city'] ?? ''); ?>" required>
                  </div>

                  <div class="col-md-4">
                    <label class="form-label">Area</label>
                    <input type="text" id="pg_area" name="area" class="form-control"
                      value="<?php echo htmlspecialchars($addPgValues['area'] ?? ''); ?>" required>
                  </div>

                  <div class="col-md-4">
                    <label class="form-label">Landmark</label>
                    <input type="text" id="pg_landmark" name="landmark" class="form-control"
                      value="<?php echo htmlspecialchars($addPgValues['landmark'] ?? ''); ?>">
                  </div>

                  <div class="col-md-12">
                    <label class="form-label">Search Location</label>
                    <input type="text" id="autocomplete_location" name="google_location"
                      class="form-control"
                      value="<?php echo htmlspecialchars($addPgValues['formatted_address'] ?? ''); ?>"
                      required>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Full Address</label>
                    <input type="text" name="address" class="form-control"
                      value="<?php echo htmlspecialchars($addPgValues['address'] ?? ''); ?>" required>
                  </div>

                </div>
              </div>
            </div>

          </div>

          <!-- HIDDEN FIELDS -->
          <input type="hidden" name="map_location" id="map_location">
          <input type="hidden" name="latitude" id="latitude">
          <input type="hidden" name="longitude" id="longitude">
          <input type="hidden" name="formatted_address" id="formatted_address">

          <!-- FACILITIES -->
          <div class="col-12">
            <div class="form-section">
              <div class="section-title">Facilities</div>

              <div class="check-grid">
                <?php
                $facilityOptions = [
                    'wifi' => 'WiFi',
                    'ac' => 'AC',
                    'laundry' => 'Laundry',
                    'parking' => 'Parking',
                    'cctv' => 'CCTV',
                    'security' => 'Security',
                    'lift' => 'Lift',
                    'power_backup' => 'Power Backup'
                ];
                $postedFacilities = $_POST['facilities'] ?? [];

                foreach ($facilityOptions as $key => $label):
                ?>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox"
                      name="facilities[]" value="<?php echo $key; ?>"
                      id="facility_<?php echo $key; ?>"
                      <?php if (in_array($key, $postedFacilities, true)) echo 'checked'; ?>>

                    <label class="form-check-label" for="facility_<?php echo $key; ?>">
                      <?php echo $label; ?>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>

            </div>
          </div>

          <!-- FOOD & RULES -->
          <div class="col-12">
            <div class="form-section">
              <div class="section-title">Food & Rules</div>

              <div class="form-grid">

                <div>
                  <label class="form-label">Food Available</label>
                  <select name="food_available" class="form-select">
                    <option value="Yes">Yes</option>
                    <option value="No">No</option>
                  </select>
                </div>

                <div>
                  <label class="form-label">Meal Type</label>
                  <select name="meal_type" class="form-select">
                    <option value="">Select</option>
                    <option value="Veg">Veg</option>
                    <option value="Non-Veg">Non-Veg</option>
					<option value="Non-Veg">Both</option>
                  </select>
                </div>

                <div>
                  <label class="form-label">Gate Time</label>
                  <input type="time" name="gate_time" class="form-control">
                </div>

                <div>
                  <label class="form-label">Visitors Allowed</label>
                  <select name="visitors_allowed" class="form-select">
                    <option value="Yes">Yes</option>
                    <option value="No">No</option>
                  </select>
                </div>

              </div>
            </div>
          </div>

          <!-- IMAGE -->
          <div class="col-12">
            <div class="form-section">
              <div class="section-title">PG Image</div>
              <input type="file" name="pg_image" class="form-control" accept="image/*">
            </div>
          </div>

        </div>

        <!-- FOOTER -->
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="add_pg" class="btn btn-success">Add PG</button>
        </div>

      </form>

    </div>
  </div>
</div>

<?php
$googlePlacesMode = 'owner';
$googlePlacesCityId = 'pg_city';
$googlePlacesAreaFieldId = 'pg_area';
$googlePlacesLandmarkId = 'pg_landmark';
include __DIR__ . '/google_places_autocomplete.php';
?>