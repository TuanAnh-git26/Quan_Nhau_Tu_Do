<script setup>
import { pages } from '../pages'

defineProps({ page: { type: String, required: true } })
</script>

<template>
  <div class="page-intro">
    <h1>{{ pages[page].title }}</h1>
    <p>{{ pages[page].description }}</p>
  </div>
</template>
