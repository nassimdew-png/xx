const express = require('express');
const app = express();
const mongoose = require('mongoose');
app.use(express.json());

// اتصل بقاعدة البيانات (عدّل الرابط حسب إعداداتك)
mongoose.connect('mongodb://localhost:27017/clinic', {
  useNewUrlParser: true,
  useUnifiedTopology: true,
});

app.get('/', (req, res) => {
  res.send('Clinic Management API');
});

const PORT = process.env.PORT || 5000;
app.listen(PORT, () => {
  console.log(`Server is running on port ${PORT}`);
});