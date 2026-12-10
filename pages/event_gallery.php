
<?php if (!empty($galleryImages)): ?>

    <section class="event-gallery-section">

        <h2>Take a closer look</h2>

        <div class="event-gallery">

            <?php foreach ($galleryImages as $image): ?>

                <?php
                $imagePath = '../' . ltrim($image['image_url'], '/');
                ?>

                <button
                    type="button"
                    class="gallery-image lightbox-trigger"
                    data-image="<?= escapeHTML($imagePath) ?>"
                    aria-label="Enlarge event gallery image"
                >

                    <img
                        src="<?= escapeHTML($imagePath) ?>"
                        alt="Additional photo of the event"
                    >

                </button>

            <?php endforeach; ?>

        </div>

    </section>

<?php endif; ?>
