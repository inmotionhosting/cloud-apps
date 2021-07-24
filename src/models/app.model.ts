import mongoose from 'mongoose';
import { toJSON, paginate } from './plugins';

const { Schema } = mongoose;
const appSchema = new Schema(
	{
		name: {
			type: String,
			required: true,
			trim: true,
		},
		description: {
			type: String,
			required: false,
			trim: true,
			maxLength: 200,
		},
		chart: {
			type: String,
			required: true,
			trim: true,
			maxLength: 50,
		},
		replicas: {
			type: Number,
			min: 1,
			max: 5,
		},
		appVersion: {
			type: String,
			required: true,
			trim: true,
			maxLength: 20,
		},
		chartVersion: {
			type: String,
			required: true,
			trim: true,
			maxLength: 20,
		},
	},
	{
		timestamps: true,
	}
);

// add plugin that converts mongoose to json
appSchema.plugin( toJSON );
appSchema.plugin( paginate );

/**
 * @typedef AppModel
 */
export const AppModel = mongoose.model( 'App', appSchema );