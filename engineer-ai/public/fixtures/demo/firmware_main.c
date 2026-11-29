/* DemoBoard main.c — sample for Firmware AI */
#include <stdio.h>
#include "driver/gpio.h"

#define LED_PIN GPIO_NUM_13

void app_main(void) {
    gpio_set_direction(LED_PIN, GPIO_MODE_OUTPUT);
    while (1) {
        gpio_set_level(LED_PIN, 1);
        // TODO: replace busy wait with vTaskDelay
        for (volatile int i = 0; i < 1000000; i++) {}
        gpio_set_level(LED_PIN, 0);
        for (volatile int i = 0; i < 1000000; i++) {}
    }
}
