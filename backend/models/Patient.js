const mongoose = require('mongoose');

const patientSchema = new mongoose.Schema({
  name: { type: String, required: true },
  birthDate: Date,
  phone: String,
  address: String,
  medicalHistory: String
});

module.exports = mongoose.model('Patient', patientSchema);