import * as skinview3d from "skinview3d";

const randomBetween = (min, max) => Math.random() * (max - min) + min;

for (const element of document.getElementsByClassName("skin_viewer")) {
    const viewer = new skinview3d.SkinViewer({
        canvas: element,
        width: element.clientWidth || 200,
        height: element.clientHeight || 300,
        skin: element.dataset.skin,
        enableControls: true,
    });
    viewer.animation = new skinview3d.WalkingAnimation();
    viewer.animation.speed = randomBetween(0.35, 0.6);
    viewer.animation.progress = randomBetween(0, 100);
    viewer.controls.enabled = element.dataset.control === "true";
}
