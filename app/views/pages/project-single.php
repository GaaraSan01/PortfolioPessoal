<section class="page-hero project-single-hero">
    <div class="container">
        <a href="<?= url('projects') ?>" class="back-link reveal-hero">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
            Todos os projetos
        </a>
        <span class="section-label reveal-hero"><?= View::escape($project['category']) ?> · <?= View::escape($project['year']) ?></span>
        <h1 class="reveal-hero delay-1"><?= View::escape($project['title']) ?></h1>
        <p class="hero-sub reveal-hero delay-2"><?= View::escape($project['description']) ?></p>
    </div>
</section>

<!-- Imagem Principal -->
<?php if (!empty($project['image'])): ?>
<div class="project-single-cover reveal">
    <img src="<?= View::escape($project['image_url']) ?>" alt="<?= View::escape($project['title']) ?>">
</div>
<?php endif; ?>

<!-- Conteúdo -->
<section class="project-single-content">
    <div class="container">
        <div class="project-single-grid">
            <!-- Coluna principal -->
            <div class="project-description reveal">
                <h2>Sobre o Projeto</h2>
                <p><?= nl2br(View::escape($project['long_description'] ?? $project['description'])) ?></p>
            </div>

            <!-- Sidebar -->
            <aside class="project-sidebar reveal delay-1">
                <!-- Tecnologias -->
                <?php if (!empty($project['technologies'])): ?>
                <div class="sidebar-block">
                    <h4>Tecnologias</h4>
                    <ul class="tech-tags">
                        <?php foreach ($project['technologies'] as $tech): ?>
                        <li><?= View::escape($tech) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- Ano -->
                <div class="sidebar-block">
                    <h4>Ano</h4>
                    <p><?= htmlspecialchars($project['year']) ?></p>
                </div>

                <!-- Categoria -->
                <div class="sidebar-block">
                    <h4>Categoria</h4>
                    <p><?= htmlspecialchars($project['category']) ?></p>
                </div>

                <!-- Link Externo -->
                <?php if (!empty($project['url'])): ?>
                <a href="<?= htmlspecialchars($project['url']) ?>" target="_blank" rel="noopener" class="project-cta-btn hover-trigger">
                    Abrir site
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7h10v10"/><path d="M7 17 17 7"/></svg>
                </a>
                <?php endif; ?>
            </aside>
        </div>

        <?php if (!empty($gallery['images'])):
            $galleryImages = $gallery['images'];
            $galleryCount = count($galleryImages);
            $isSlider = $gallery['mode'] === 'slider';
        ?>
        <section class="project-gallery <?= $isSlider ? 'project-gallery--slider' : 'project-gallery--grid' ?>"
            data-project-gallery aria-labelledby="project-gallery-title"
            <?php if ($isSlider): ?>role="region" aria-roledescription="carrossel"<?php endif; ?>>
            <h2 id="project-gallery-title">Galeria</h2>

            <div class="project-gallery-track" data-gallery-track
                <?php if ($isSlider): ?>tabindex="0" aria-label="Imagens do projeto"<?php endif; ?>>
                <?php foreach ($galleryImages as $i => $item):
                    $src = ProjectGallery::url($item['src']);
                    $caption = $item['caption'] ?? '';
                    $alt = $caption !== '' ? $caption : $project['title'] . ' — imagem ' . ($i + 1);
                ?>
                <figure class="project-gallery-item"
                    <?php if ($isSlider): ?>role="group" aria-roledescription="slide" aria-label="<?= ($i + 1) . ' de ' . $galleryCount ?>"<?php endif; ?>>
                    <a href="<?= View::escape($src) ?>" class="project-gallery-link" data-gallery-open="<?= $i ?>"
                        aria-label="Ampliar: <?= View::escape($alt) ?>">
                        <img src="<?= View::escape($src) ?>" alt="<?= View::escape($alt) ?>" loading="lazy" decoding="async">
                    </a>
                    <?php if ($caption !== ''): ?>
                    <figcaption><?= View::escape($caption) ?></figcaption>
                    <?php endif; ?>
                </figure>
                <?php endforeach; ?>
            </div>

            <?php if ($isSlider && $galleryCount > 1): ?>
            <div class="project-gallery-controls" data-gallery-controls hidden>
                <button type="button" data-gallery-prev aria-label="Imagem anterior">←</button>
                <span data-gallery-status aria-live="polite" aria-atomic="true">1 / <?= $galleryCount ?></span>
                <button type="button" data-gallery-next aria-label="Próxima imagem">→</button>
            </div>
            <div class="project-gallery-thumbs" data-gallery-controls hidden>
                <?php foreach ($galleryImages as $i => $item): ?>
                <button type="button" data-gallery-thumb="<?= $i ?>" aria-label="Ver imagem <?= $i + 1 ?>"
                    <?= $i === 0 ? 'aria-current="true"' : '' ?>>
                    <img src="<?= View::escape(Media::thumb($item['src'])) ?>" alt="" loading="lazy" decoding="async">
                </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <dialog class="project-gallery-dialog" data-gallery-dialog aria-label="Imagem ampliada">
                <button type="button" class="project-gallery-close" data-gallery-close aria-label="Fechar imagem ampliada">×</button>
                <figure>
                    <img data-gallery-dialog-image alt="">
                    <figcaption data-gallery-dialog-caption></figcaption>
                </figure>
                <?php if ($galleryCount > 1): ?>
                <div class="project-gallery-controls">
                    <button type="button" data-gallery-dialog-prev aria-label="Imagem anterior">←</button>
                    <span data-gallery-dialog-status aria-live="polite" aria-atomic="true"></span>
                    <button type="button" data-gallery-dialog-next aria-label="Próxima imagem">→</button>
                </div>
                <?php endif; ?>
            </dialog>
        </section>
        <?php endif; ?>

        <!-- Navegação entre projetos -->
        <div class="project-nav reveal">
            <a href="<?= url('projects') ?>" class="project-nav-back hover-trigger">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                Todos os projetos
            </a>
        </div>
    </div>
</section>
