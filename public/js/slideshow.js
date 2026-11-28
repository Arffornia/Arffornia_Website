document.addEventListener('DOMContentLoaded', () => {
    const slideshowContainer = document.querySelector('.slideshow-container');

    if (!slideshowContainer) {
        return;
    }

    let slides = [];
    let currentIndex = 0;
    const slideInterval = 3000;

    async function fetchAndCreateSlides() {
        try {
            const response = await fetch('/api/launcherImages');
            if (!response.ok) {
                throw new Error('Failed to fetch launcher images');
            }
            const imageDataArray = await response.json();

            if (!imageDataArray || imageDataArray.length === 0) {
                slideshowContainer.innerHTML = `<p>${window.ArfforniaI18n?.widgets?.slideshow_empty ?? 'slideshow_empty'}</p>`;
                return;
            }

            slideshowContainer.innerHTML = '';
            imageDataArray.forEach(imageData => {
                const img = document.createElement('img');
                img.src = imageData.path;
                img.className = 'slide';
                img.addEventListener('error', () => img.remove());
                slideshowContainer.appendChild(img);
            });

            slides = slideshowContainer.querySelectorAll('.slide');
            if (slides.length > 0) {
                slides[ 0 ].classList.add('active');
                if (slides.length > 1) {
                    setInterval(nextSlide, slideInterval);
                }
            }
        } catch (error) {
            console.error('Slideshow error:', error);
            slideshowContainer.innerHTML = `<p>${window.ArfforniaI18n?.widgets?.slideshow_error ?? 'slideshow_error'}</p>`;
        }
    }

    function nextSlide() {
        const oldActiveSlide = slides[ currentIndex ];

        slides.forEach(slide => slide.classList.remove('previous'));

        currentIndex = (currentIndex + 1) % slides.length;
        const newActiveSlide = slides[ currentIndex ];

        oldActiveSlide.classList.remove('active');
        oldActiveSlide.classList.add('previous');

        newActiveSlide.classList.add('active');
    }

    fetchAndCreateSlides();
});
